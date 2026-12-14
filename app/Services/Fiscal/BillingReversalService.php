<?php

namespace App\Services\Fiscal;

use App\Models\BillingCycle;
use App\Models\FiscalDocument;
use App\Services\Cnab\BankSlipReversalService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BillingReversalService
{
    public function __construct(
        private readonly BankSlipReversalService $bankSlipReversalService,
    ) {}

    public function reverse(BillingCycle $cycle): void
    {
        if ($cycle->status !== 'invoiced') {
            throw new InvalidArgumentException('Somente ciclos faturados podem ser estornados.');
        }

        $title = $cycle->financialTitle;

        if ($title === null) {
            throw new InvalidArgumentException('Ciclo sem título financeiro vinculado.');
        }

        if ((float) $title->paid_amount > 0 || $title->status === 'paid') {
            throw new InvalidArgumentException('Estorne o recebimento antes de estornar o faturamento.');
        }

        $fiscalDocuments = FiscalDocument::query()
            ->where('billing_cycle_id', $cycle->id)
            ->whereNotIn('status', ['cancelled', 'inutilized', 'denied'])
            ->get();
        $registered = $fiscalDocuments->first(fn (FiscalDocument $document) => $this->isRegisteredWithAuthority($document));

        if ($registered !== null) {
            throw new InvalidArgumentException(
                'O documento fiscal '.($registered->number ?? $registered->type?->value ?? '').' já foi autorizado. Cancele-o no Fiscal antes de estornar o faturamento.'
            );
        }

        DB::transaction(function () use ($cycle, $title, $fiscalDocuments) {
            $this->bankSlipReversalService->handleTitleCancellation($title, 'billing_reversal');

            // Fatura de locação (documento interno) e notas ainda não transmitidas saem junto com a cobrança.
            foreach ($fiscalDocuments as $fiscalDocument) {
                $fiscalDocument->update(['status' => 'cancelled']);

                activity()
                    ->performedOn($fiscalDocument)
                    ->withProperties(['action' => 'cancelled', 'source' => 'billing_reversal'])
                    ->log('Documento fiscal cancelado por estorno de faturamento');
            }

            $title->update(['status' => 'cancelled']);

            activity()
                ->performedOn($title)
                ->withProperties(['action' => 'cancelled', 'source' => 'billing_reversal'])
                ->log('Título cancelado por estorno de faturamento');

            // Estorno ≠ cancelamento do ciclo: volta a pending para poder faturar de novo (RN-AUD-03 / RN-FAT-01).
            $cycle->update(['status' => 'pending']);

            activity()
                ->performedOn($cycle)
                ->withProperties(['action' => 'billing_reversed', 'previous_title_id' => $title->id])
                ->log('Faturamento estornado; ciclo disponível para nova cobrança');
        });
    }

    /**
     * Já está no órgão (SEFAZ/prefeitura): só o cancelamento fiscal desfaz. A fatura de locação é interna.
     */
    private function isRegisteredWithAuthority(FiscalDocument $document): bool
    {
        if ($document->isRentalInvoice()) {
            return false;
        }

        return in_array((string) $document->status, ['authorized', 'issued'], true) || filled($document->access_key);
    }
}
