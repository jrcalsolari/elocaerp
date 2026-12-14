<?php

namespace App\Services\Fiscal;

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FiscalDocumentService
{
    public function __construct(
        private readonly FiscalDocumentBuilderService $builder,
        private readonly FiscalBillingService $billingService,
        private readonly FiscalTransmissionGate $transmissionGate,
        private readonly FiscalTransmitter $transmitter,
        private readonly SaleStockReservationService $saleStockReservation,
    ) {}

    /**
     * cStat em que a SEFAZ já registrou o número (denegação, duplicidade, inutilização): a reemissão pega outro.
     *
     * @var list<string>
     */
    private const NUMBER_CONSUMED_STATUS_CODES = ['110', '204', '205', '206', '301', '302', '303', '539'];

    public function emit(FiscalDocument $document, bool $async = true): FiscalDocument
    {
        if ($document->status === 'authorized') {
            return $document;
        }

        if (in_array((string) $document->status, ['cancelled', 'inutilized', 'denied'], true)) {
            throw ValidationException::withMessages([
                'fiscal' => 'Documento fiscal encerrado não pode ser transmitido.',
            ]);
        }

        $blocked = $this->transmitter->consumoIndevidoMessage($document);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['fiscal' => $blocked]);
        }

        if ($document->items()->count() === 0 && $document->type?->isFiscalTransmission()) {
            $document = $this->builder->enrichFiscalPayload($document)->fresh();
        }

        $this->transmissionGate->assertReady($document);

        if ($this->shouldRefreshTaxes($document)) {
            $document = $this->billingService->refreshTaxes($document)->fresh();
        }

        if ($async && ! config('fiscal.sync_transmission', false)) {
            $document->update(['status' => 'pending']);

            return $this->transmitter->dispatch($document->fresh());
        }

        return $this->transmitter->transmitNow($document->fresh());
    }

    public function emitFromOrigin(
        CommercialDocument|BillingCycle $origin,
        FiscalDocumentType $type,
        bool $async = true,
    ): FiscalDocument {
        return DB::transaction(function () use ($origin, $type, $async) {
            $document = $this->resolveOrCreateDocument($origin, $type);

            $blocked = $this->transmitter->consumoIndevidoMessage($document);
            if ($blocked !== null) {
                throw ValidationException::withMessages(['fiscal' => $blocked]);
            }

            if ($origin instanceof CommercialDocument
                && $origin->type === CommercialDocumentType::Sale
                && $type === FiscalDocumentType::Nfe
                && ! filled($origin->pdv_session_id)) {
                $sale = $origin->fresh(['items.product']);
                $this->saleStockReservation->assertCanInvoice($sale);
                $this->saleStockReservation->fulfill($sale);
            }

            $document = $this->prepareRejectedForReissue($document);

            return $this->emit($document, $async);
        });
    }

    /**
     * QA2-COM-057: NF-e rejeitada nunca foi autorizada, então a reemissão do mesmo documento volta a rascunho
     * mantendo número e série (sem lacuna na numeração). O número só é descartado quando a SEFAZ já o registrou
     * (duplicidade, inutilização, denegação) ou quando a filial mudou de ambiente. Consumo indevido (656) segue
     * bloqueado até a espera. A rejeição anterior fica no histórico (`metadata.previous_rejections`).
     */
    public function prepareRejectedForReissue(FiscalDocument $document): FiscalDocument
    {
        $code = trim((string) $document->status_code);

        if ((string) $document->status !== 'rejected' || $code === '656') {
            return $document;
        }

        $document->loadMissing('branch');
        $branchEnvironment = $document->branch?->fiscal_environment ?? 'homologation';
        $keepNumber = filled($document->number)
            && ! in_array($code, self::NUMBER_CONSUMED_STATUS_CODES, true)
            && (blank($document->environment) || $document->environment === $branchEnvironment);

        $metadata = (array) ($document->metadata ?? []);
        $metadata['previous_rejections'] = array_values(array_merge((array) ($metadata['previous_rejections'] ?? []), [[
            'number' => $document->number,
            'series' => $document->series,
            'status_code' => $code !== '' ? $code : null,
            'status_message' => $document->status_message,
            'rejected_at' => $document->updated_at?->toIso8601String(),
            'number_reused' => $keepNumber,
        ]]));

        $document->update([
            'status' => 'draft',
            'status_code' => null,
            'status_message' => null,
            'number' => $keepNumber ? $document->number : null,
            'environment' => $keepNumber ? $document->environment : null,
            'issue_date' => now()->toDateString(),
            'access_key' => null,
            'protocol' => null,
            'receipt' => null,
            'authorized_at' => null,
            'metadata' => $metadata,
        ]);

        return $document->fresh();
    }

    /**
     * @deprecated Use emit() — mantido para compatibilidade de testes legados.
     */
    public function emitStub(FiscalDocument $document): FiscalDocument
    {
        return $this->emit($document, config('fiscal.sync_transmission', true));
    }

    public function consult(FiscalDocument $document): FiscalDocument
    {
        return $this->transmitter->consultReceipt($document);
    }

    private function shouldRefreshTaxes(FiscalDocument $document): bool
    {
        return $document->commercial_document_id
            && in_array($document->type, [FiscalDocumentType::Nfe, FiscalDocumentType::Nfce], true)
            && in_array((string) $document->status, ['draft', 'rejected'], true);
    }

    private function resolveOrCreateDocument(
        CommercialDocument|BillingCycle $origin,
        FiscalDocumentType $type,
    ): FiscalDocument {
        if ($origin instanceof BillingCycle) {
            $existing = FiscalDocument::query()
                ->where('billing_cycle_id', $origin->id)
                ->where('type', $type)
                ->whereNotIn('status', ['cancelled'])
                ->latest()
                ->first();

            if ($existing) {
                return $existing;
            }

            $result = $this->billingService->billFromCycle($origin);

            return $result['documents']->first(
                fn (FiscalDocument $doc) => $doc->type === $type,
            ) ?? $result['primary'];
        }

        $existing = $origin->fiscalDocuments()
            ->where('type', $type)
            ->whereIn('status', ['draft', 'pending', 'issued', 'rejected'])
            ->latest()
            ->first();

        if ($existing) {
            if ($existing->status === 'issued') {
                $existing->update(['status' => 'draft', 'number' => null]);
            }

            return $existing->fresh();
        }

        $document = $this->billingService->createFromDocument($origin, $type);
        $document->update(['status' => 'draft', 'number' => null]);

        return $document->fresh();
    }
}
