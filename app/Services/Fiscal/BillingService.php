<?php

namespace App\Services\Fiscal;

use App\Enums\FinancialTitleType;
use App\Exceptions\BillingBlockedException;
use App\Models\BillingCycle;
use App\Models\FinancialTitle;
use App\Support\Fiscal\BillingCycleBillability;
use Illuminate\Support\Facades\DB;

class BillingService
{
    public function __construct(
        private readonly FiscalBillingService $fiscalBillingService,
    ) {}

    /**
     * Fatura o ciclo: gera o documento fiscal, cria o título a receber e marca o ciclo como faturado,
     * tudo na mesma transação. O ciclo é relido com trava, então dois faturamentos simultâneos do
     * mesmo ciclo (botão, lote, rotina diária, aprovação da locação, IA) não geram cobrança em dobro.
     *
     * @throws BillingBlockedException quando o ciclo não pode ser faturado (inclusive se já foi faturado)
     */
    public function generateFromCycle(BillingCycle $cycle): FinancialTitle
    {
        return DB::transaction(function () use ($cycle) {
            $locked = BillingCycle::query()->whereKey($cycle->getKey())->lockForUpdate()->firstOrFail();
            $title = $this->billLockedCycle($locked);

            $locked->update(['status' => 'invoiced']);
            $cycle->setRawAttributes($locked->getAttributes(), true);

            return $title;
        });
    }

    private function billLockedCycle(BillingCycle $cycle): FinancialTitle
    {
        $reason = BillingCycleBillability::blockingReason($cycle);

        if ($reason !== null) {
            throw new BillingBlockedException($reason);
        }

        $result = $this->fiscalBillingService->billFromCycle($cycle);
        $primary = $result['primary'];

        $cycle->load('commercialDocument.parties.partner');
        $partner = $cycle->commercialDocument?->parties()->whereIn('role', ['customer', 'client'])->first()?->partner;
        $documentMetadata = $cycle->commercialDocument?->metadata ?? [];
        $paymentMethodId = $documentMetadata['payment_method_id'] ?? null;

        $withholdingLines = $primary->withholdings['lines'] ?? [];
        $withholdingDescription = collect($withholdingLines)
            ->map(fn ($line) => ($line['revenue_code'] ?? '').': R$ '.number_format((float) ($line['amount'] ?? 0), 2, ',', '.'))
            ->implode('; ');

        $description = 'Faturamento ciclo '.$cycle->cycle_number;
        if ($withholdingDescription !== '') {
            $description .= ' (retenções: '.$withholdingDescription.')';
        }

        return FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable,
            'status' => 'open',
            'partner_id' => $partner?->id ?? $primary->partner_id,
            'commercial_document_id' => $cycle->commercial_document_id,
            'billing_cycle_id' => $cycle->id,
            'fiscal_document_id' => $primary->id,
            'gross_amount' => $primary->gross_amount,
            'withholding_amount' => $primary->withholding_amount,
            'amount' => $primary->net_amount,
            'due_date' => $cycle->due_date ?? now()->addDays(30),
            'description' => $description,
            'payment_method_id' => $paymentMethodId,
        ]);
    }
}
