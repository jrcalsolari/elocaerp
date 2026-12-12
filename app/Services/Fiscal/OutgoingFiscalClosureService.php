<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Exceptions\CancellationBlockedException;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Encerra a NF que a venda (ou outro documento comercial) deixou sem autorização.
 *
 * Cancelamento na SEFAZ só existe para nota autorizada. Número nunca autorizado
 * volta para a sequência só quando ainda é o último e não há NF posterior.
 * Se já existe documento com esse número ou com número maior, a numeração fica
 * onde está: inutiliza nas UFs que exigem, ou registra a quebra em AC, BA e SP.
 */
class OutgoingFiscalClosureService
{
    /** @var list<string> */
    private const INUTILIZATION_EXEMPT_UFS = ['AC', 'BA', 'SP'];

    private const INUTILIZATION_EXEMPT_FROM = '2026-11-01';

    /** @var list<string> */
    private const DENIED_CODES = ['110', '205', '301', '302', '303'];

    public function __construct(
        private readonly FiscalNumberingService $numbering,
        private readonly FiscalEventService $events,
    ) {}

    public function closeOpenDocuments(CommercialDocument $document): void
    {
        $open = $document->fiscalDocuments()
            ->whereIn('type', [
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfce->value,
                FiscalDocumentType::Nfse->value,
                FiscalDocumentType::RentalInvoice->value,
            ])
            ->whereIn('status', ['draft', 'rejected', 'issued'])
            ->get()
            ->sortByDesc(fn (FiscalDocument $fiscal) => (int) $fiscal->number);

        foreach ($open as $fiscal) {
            $this->closeOne($fiscal, $document);
        }
    }

    private function closeOne(FiscalDocument $fiscal, CommercialDocument $origin): void
    {
        if ($fiscal->status === 'issued' && filled($fiscal->protocol)) {
            throw new CancellationBlockedException([
                'documento fiscal emitido com protocolo ainda não cancelado na SEFAZ',
            ]);
        }

        $fiscal->loadMissing('branch');

        if (blank($fiscal->number)) {
            $this->mark($fiscal, 'cancelled', 'Documento descartado no cancelamento da venda. Não houve numeração fiscal.');

            return;
        }

        if ($this->alreadyInutilized($fiscal)) {
            $this->mark($fiscal, 'inutilized', 'Numeração já inutilizada na SEFAZ. Sem nova transmissão.');

            return;
        }

        if (in_array((string) $fiscal->status_code, self::DENIED_CODES, true)) {
            $this->mark($fiscal, 'denied', 'Uso denegado. A numeração permanece consumida, sem cancelamento nem inutilização.');

            return;
        }

        if ($this->siblingConsumedNumber($fiscal)) {
            $this->mark(
                $fiscal,
                'cancelled',
                'Numeração já utilizada em outro documento fiscal. Encerrado sem nova transmissão.',
            );

            return;
        }

        $branch = $fiscal->branch;
        $released = $branch instanceof Branch
            && $fiscal->type instanceof FiscalDocumentType
            && $this->numbering->release(
                $branch,
                $fiscal->type,
                (string) ($fiscal->series ?: '1'),
                (string) $fiscal->number,
                $fiscal->id,
            );

        if ($released) {
            $releasedNumber = (string) $fiscal->number;
            $fiscal->update([
                'status' => 'cancelled',
                'number' => null,
                'status_code' => null,
                'status_message' => 'Numeração '.$releasedNumber.' devolvida à sequência no cancelamento da venda. Não havia NF posterior.',
                'metadata' => array_merge($fiscal->metadata ?? [], [
                    'released_number' => $releasedNumber,
                    'closed_with' => $origin->number,
                ]),
            ]);

            return;
        }

        $this->closeGap($fiscal, $origin);
    }

    private function closeGap(FiscalDocument $fiscal, CommercialDocument $origin): void
    {
        $type = $fiscal->type;
        $transmitsNumber = $type instanceof FiscalDocumentType
            && in_array($type, [FiscalDocumentType::Nfe, FiscalDocumentType::Nfce], true);

        if (! $transmitsNumber || $this->inutilizationDispensed($fiscal)) {
            $reason = $transmitsNumber
                ? 'Numeração não utilizada. A UF dispensa o pedido de inutilização (Ajuste SINIEF 40/26 e 38/26). Sem nova transmissão.'
                : 'Documento não autorizado encerrado no cancelamento da venda. A numeração não foi reaproveitada.';
            $this->mark($fiscal, 'cancelled', $reason);

            return;
        }

        try {
            $event = $this->events->registerInutilization(
                $fiscal,
                'Cancelamento da venda '.$origin->number.' antes da autorização da NF-e.',
            );
        } catch (InvalidArgumentException $exception) {
            throw new CancellationBlockedException([$exception->getMessage()]);
        }

        if ($event->status !== 'authorized') {
            $reason = (string) ($event->metadata['xMotivo'] ?? 'A SEFAZ não aceitou a inutilização.');

            throw new CancellationBlockedException([$reason]);
        }

        $this->mark($fiscal, 'inutilized', 'Numeração inutilizada no cancelamento da venda, porque já havia NF posterior.');
    }

    private function siblingConsumedNumber(FiscalDocument $fiscal): bool
    {
        $branch = $fiscal->branch;

        if (! $branch instanceof Branch || ! $fiscal->type instanceof FiscalDocumentType) {
            return false;
        }

        $environment = $fiscal->environment ?? $branch->fiscal_environment ?? 'homologation';

        return FiscalDocument::query()
            ->where('branch_id', $branch->id)
            ->where('type', $fiscal->type->value)
            ->where('series', $fiscal->series ?: '1')
            ->where(function ($query) use ($environment) {
                $query->where('environment', $environment)->orWhereNull('environment');
            })
            ->whereKeyNot($fiscal->id)
            ->whereRaw('CAST(number AS '.$this->integerCast().') = ?', [(int) $fiscal->number])
            ->where(function ($query) {
                $query->whereIn('status', ['authorized', 'inutilized', 'denied'])
                    ->orWhere(function ($query) {
                        $query->where('status', 'cancelled')->whereNotNull('protocol')->where('protocol', '!=', '');
                    });
            })
            ->exists();
    }

    private function alreadyInutilized(FiscalDocument $fiscal): bool
    {
        if ((string) $fiscal->status_code === '206') {
            return true;
        }

        return FiscalDocumentEvent::query()
            ->where('fiscal_document_id', $fiscal->id)
            ->where('event_type', 'inutilizacao')
            ->where('status', 'authorized')
            ->exists();
    }

    private function inutilizationDispensed(FiscalDocument $fiscal): bool
    {
        $address = $fiscal->branch?->address;
        $state = strtoupper((string) (is_array($address) ? ($address['state'] ?? '') : ''));

        return in_array($state, self::INUTILIZATION_EXEMPT_UFS, true)
            && Carbon::now()->startOfDay()->gte(Carbon::parse(self::INUTILIZATION_EXEMPT_FROM));
    }

    private function integerCast(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED';
    }

    private function mark(FiscalDocument $fiscal, string $status, string $message): void
    {
        $fiscal->update([
            'status' => $status,
            'status_message' => $message,
        ]);
    }
}
