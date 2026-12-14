<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Commercial\CommercialDocumentStatusService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleBillingService
{
    public function __construct(
        private readonly CommercialDocumentStatusService $statusService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly FiscalDocumentService $fiscalDocumentService,
        private readonly FiscalSettingService $fiscalSettings,
        private readonly AutoFiscalEmissionService $autoFiscalEmission,
        private readonly SaleStockReservationService $saleStockReservation,
    ) {}

    /**
     * @return array{
     *     sale: CommercialDocument,
     *     fiscal_document: ?FiscalDocument,
     *     financial_titles: Collection<int, FinancialTitle>,
     *     message: string,
     * }
     */
    public function bill(CommercialDocument $sale): array
    {
        $this->assertSale($sale);
        $this->assertCanBill($sale);

        return DB::transaction(function () use ($sale) {
            $sale = $sale->fresh(['items.product', 'parties.partner', 'branch', 'fiscalDocuments']);

            if (! $this->isApproved($sale)) {
                $sale = $this->statusService->transition($sale, CommercialDocumentStatus::Approved->value);
                $sale = $sale->fresh(['items.product', 'parties.partner', 'branch', 'fiscalDocuments']);
            }

            $fiscalDocument = $this->primarySaleNfe($sale);

            if ($fiscalDocument === null || in_array((string) $fiscalDocument->status, ['draft', 'rejected'], true)) {
                $fiscalDocument = $this->fiscalDocumentService->emitFromOrigin($sale, FiscalDocumentType::Nfe);
            }

            $titles = $this->postingService->postFromCommercialDocument(
                $sale,
                fiscalDocument: $fiscalDocument,
            );

            $fiscalDocument = $fiscalDocument->fresh();
            $statusLabel = $fiscalDocument->status instanceof \BackedEnum
                ? $fiscalDocument->status->value
                : (string) $fiscalDocument->status;

            $sale = $sale->fresh(['fiscalDocuments', 'financialTitles']);

            if ($statusLabel === 'authorized') {
                $sale = $this->completeIfAuthorized($sale);
            }

            $message = match ($statusLabel) {
                'authorized' => 'Venda finalizada. NF-e autorizada.',
                'rejected' => 'A NF-e foi rejeitada. O financeiro já lançado foi mantido.',
                default => "Venda faturada. NF-e: {$statusLabel}.",
            };

            return [
                'sale' => $sale->fresh(['fiscalDocuments', 'financialTitles']),
                'fiscal_document' => $fiscalDocument,
                'financial_titles' => $titles,
                'message' => $message,
                'bill_feedback' => $this->buildBillFeedback($sale, $fiscalDocument),
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildBillFeedback(CommercialDocument $sale, FiscalDocument $fiscalDocument): ?array
    {
        $status = $fiscalDocument->status instanceof \BackedEnum
            ? $fiscalDocument->status->value
            : (string) $fiscalDocument->status;

        if ($status === 'authorized') {
            $number = $fiscalDocument->number;

            return [
                'outcome' => 'authorized',
                'sale_id' => $sale->id,
                'title' => filled($number) ? "DANFE — NF {$number}" : 'DANFE — NF-e autorizada',
            ];
        }

        if ($status === 'rejected') {
            $code = trim((string) ($fiscalDocument->status_code ?? ''));
            $reason = trim((string) ($fiscalDocument->status_message ?? 'A SEFAZ rejeitou a NF-e.'));
            $detail = $code !== '' ? "{$code} — {$reason}" : $reason;

            return [
                'outcome' => 'rejected',
                'sale_id' => $sale->id,
                'fiscal_document_id' => $fiscalDocument->id,
                'status_code' => $code !== '' ? $code : null,
                'title' => 'NF-e rejeitada pela SEFAZ',
                'detail' => $detail,
            ];
        }

        return null;
    }

    /**
     * Venda com NF-e autorizada e título lançado sai de "aprovada" para "finalizada".
     * Não transmite nada: só alinha a situação comercial ao que já aconteceu.
     */
    public function completeIfAuthorized(CommercialDocument $sale): CommercialDocument
    {
        $this->assertSale($sale);
        $sale->loadMissing('fiscalDocuments');

        $fiscal = $this->primarySaleNfe($sale);
        $fiscalStatus = $fiscal?->status instanceof \BackedEnum
            ? $fiscal->status->value
            : (string) ($fiscal->status ?? '');

        if ($fiscalStatus !== 'authorized' || ! $this->postingService->alreadyPosted($sale)) {
            return $sale;
        }

        $current = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($current !== CommercialDocumentStatus::Approved->value) {
            return $sale;
        }

        return $this->statusService->transition($sale, CommercialDocumentStatus::Completed->value);
    }

    /**
     * @return array{
     *     primary_nfe: ?array<string, mixed>,
     *     can_generate_return: bool,
     *     can_reopen_for_edit: bool,
     * }
     */
    public function listRowMeta(CommercialDocument $sale): array
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            return [
                'primary_nfe' => null,
                'can_generate_return' => false,
                'can_reopen_for_edit' => false,
            ];
        }

        $sale->loadMissing(['fiscalDocuments.partner', 'parties.partner']);

        $reopening = app(SaleReopeningService::class);

        return [
            'primary_nfe' => $this->serializeFiscal($this->primarySaleNfe($sale)),
            'can_generate_return' => $reopening->hasAuthorizedSaleNfe($sale),
            'can_reopen_for_edit' => $reopening->canReopenForEditing($sale),
        ];
    }

    /**
     * @return array{can_bill: bool, reason: ?string, primary_fiscal: ?array<string, mixed>, finance_posted: bool, bill_action: ?string}
     */
    public function presentation(CommercialDocument $sale): array
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            return ['can_bill' => false, 'reason' => null, 'primary_fiscal' => null, 'finance_posted' => false, 'bill_action' => null];
        }

        $fiscal = $this->serializeFiscal($this->primarySaleNfe($sale->loadMissing('fiscalDocuments'))
            ?? $this->primaryPdvNfce($sale));
        $financePosted = $this->postingService->alreadyPosted($sale);
        // QA2-COM-056: o aviso e a trava de certificado usam a filial da venda, não a filial principal.
        $fiscalReadiness = app(FiscalEmissionReadinessService::class)->summaryForDocumentBranch($sale->branch_id);

        try {
            $this->assertCanBill($sale, skipApprovedCheck: true);
            $canBill = ! $this->isFullyBilled($sale);
            $reason = $canBill ? null : 'Venda já faturada.';
        } catch (InvalidArgumentException $exception) {
            $pdvNfceAuthorized = filled($sale->pdv_session_id)
                && ($fiscal['type'] ?? null) === FiscalDocumentType::Nfce->value
                && ($fiscal['status'] ?? null) === 'authorized';

            return [
                'can_bill' => false,
                // QA2-COM-077: venda do PDV com NFC-e autorizada não tem pendência a avisar.
                'reason' => $pdvNfceAuthorized ? null : $exception->getMessage(),
                'primary_fiscal' => $fiscal,
                'finance_posted' => $financePosted,
                'bill_action' => null,
                'fiscal_readiness' => $fiscalReadiness,
            ];
        }

        $fiscalStatus = (string) ($fiscal['status'] ?? '');
        $hasCancelledNfe = $sale->fiscalDocuments->contains(
            fn (FiscalDocument $doc) => ($doc->type instanceof FiscalDocumentType ? $doc->type->value : (string) $doc->type) === FiscalDocumentType::Nfe->value
                && (string) ($doc->status instanceof \BackedEnum ? $doc->status->value : $doc->status) === 'cancelled',
        );
        $resend = $canBill && $financePosted && in_array($fiscalStatus, ['rejected', 'draft'], true);
        $refiscalize = $canBill && ($fiscalStatus === 'cancelled' || ($fiscal === null && $hasCancelledNfe));

        return [
            'can_bill' => $canBill,
            'reason' => $reason,
            'primary_fiscal' => $fiscal,
            'finance_posted' => $financePosted,
            'bill_action' => $canBill ? ($refiscalize ? 'refiscalize' : ($resend ? 'resend' : 'bill')) : null,
            'can_generate_return' => app(SaleReopeningService::class)->hasAuthorizedSaleNfe($sale),
            'can_reopen_for_edit' => app(SaleReopeningService::class)->canReopenForEditing($sale),
            'fiscal_readiness' => $fiscalReadiness,
        ];
    }

    public function tryAutoFiscalOnApproval(CommercialDocument $sale): ?FiscalDocument
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            return null;
        }

        if ($this->saleStockReservation->hasShortage($sale->loadMissing('items'))) {
            return null;
        }

        return $this->autoFiscalEmission->tryEmitForSale($sale);
    }

    private function assertSale(CommercialDocument $sale): void
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Documento inválido para faturamento de venda.');
        }
    }

    private function assertCanBill(CommercialDocument $sale, bool $skipApprovedCheck = false): void
    {
        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status === CommercialDocumentStatus::Cancelled->value) {
            throw new InvalidArgumentException('Venda cancelada não pode ser faturada.');
        }

        if (filled($sale->pdv_session_id)) {
            throw new InvalidArgumentException('Vendas do PDV devem emitir NFC-e no caixa.');
        }

        if ($this->fiscalSettings->autoEmitSaleNfeMode() === '0') {
            throw new InvalidArgumentException('Emissão de NF-e desabilitada nas configurações fiscais.');
        }

        $this->saleStockReservation->assertCanInvoice($sale->loadMissing('items'));

        if (! $skipApprovedCheck && $this->isFullyBilled($sale)) {
            throw new InvalidArgumentException('Esta venda já foi faturada.');
        }
    }

    private function isFullyBilled(CommercialDocument $sale): bool
    {
        $fiscal = $this->primarySaleNfe($sale->loadMissing('fiscalDocuments'));

        if ($fiscal === null) {
            return false;
        }

        if (in_array((string) $fiscal->status, ['cancelled', 'inutilized', 'denied'], true)) {
            return false;
        }

        if (in_array((string) $fiscal->status, ['pending', 'issued', 'authorized'], true)) {
            return $this->postingService->alreadyPosted($sale);
        }

        return false;
    }

    private function isApproved(CommercialDocument $sale): bool
    {
        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        return in_array($status, [
            CommercialDocumentStatus::Approved->value,
            CommercialDocumentStatus::Completed->value,
        ], true);
    }

    private function primarySaleNfe(CommercialDocument $sale): ?FiscalDocument
    {
        return $sale->fiscalDocuments
            ->filter(fn (FiscalDocument $doc) => ($doc->type instanceof FiscalDocumentType ? $doc->type->value : (string) $doc->type) === FiscalDocumentType::Nfe->value)
            ->reject(fn (FiscalDocument $doc) => in_array((string) ($doc->status instanceof \BackedEnum ? $doc->status->value : $doc->status), ['cancelled'], true))
            ->sortByDesc('created_at')
            ->first();
    }

    /**
     * QA2-COM-077: a nota da venda do PDV é a NFC-e emitida no caixa (o painel mostra "NFC-e nº … autorizada").
     */
    private function primaryPdvNfce(CommercialDocument $sale): ?FiscalDocument
    {
        if (! filled($sale->pdv_session_id)) {
            return null;
        }

        return $sale->fiscalDocuments
            ->filter(fn (FiscalDocument $doc) => ($doc->type instanceof FiscalDocumentType ? $doc->type->value : (string) $doc->type) === FiscalDocumentType::Nfce->value)
            ->reject(fn (FiscalDocument $doc) => in_array((string) ($doc->status instanceof \BackedEnum ? $doc->status->value : $doc->status), ['cancelled'], true))
            ->sortByDesc(fn (FiscalDocument $doc) => [$doc->status === 'authorized' ? 1 : 0, $doc->created_at?->getTimestamp() ?? 0])
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeFiscal(?FiscalDocument $document): ?array
    {
        if ($document === null) {
            return null;
        }

        return [
            'id' => $document->id,
            'type' => $document->type instanceof \BackedEnum ? $document->type->value : (string) $document->type,
            'status' => $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status,
            'number' => $document->number,
            'access_key' => $document->access_key,
            // QA2-X-020: o painel da venda mostra o código e o motivo da rejeição (cStat/xMotivo).
            'status_code' => $document->status_code,
            'status_message' => $document->status_message,
            'total' => $document->total,
            'issue_date' => $document->issue_date?->toDateString(),
            'partner' => $document->relationLoaded('partner') && $document->partner
                ? ['id' => $document->partner->id, 'name' => $document->partner->name]
                : null,
        ];
    }
}
