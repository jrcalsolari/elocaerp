<?php

namespace App\Http\Requests\Settings\Concerns;

use App\Enums\PaymentMethodType;
use Illuminate\Validation\Rule;

trait ValidatesPaymentMethodPayload
{
    /**
     * @return array<string, mixed>
     */
    protected function paymentMethodRules(?string $ignoreId = null, bool $nameRequired = true): array
    {
        $unique = Rule::unique('payment_methods', 'name');

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        return [
            'name' => [...($nameRequired ? ['required'] : ['sometimes', 'required']), 'string', 'max:255', $unique],
            'type' => ['nullable', 'string', 'max:30', Rule::enum(PaymentMethodType::class)],
            'active' => ['boolean'],
            'financial_account_id' => ['nullable', 'uuid', 'exists:financial_accounts,id'],
            'scope' => ['nullable', 'string', Rule::in(['receivable', 'payable', 'both'])],
            'max_installments' => ['nullable', 'integer', 'min:1', 'max:120'],
            'installment_interval_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'first_installment_offset_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'bank_fee' => ['nullable', 'numeric', 'min:0'],
            'operator_fee_percent' => ['nullable', 'numeric', 'min:0'],
            'late_fee_percent' => ['nullable', 'numeric', 'min:0'],
            'interest_percent' => ['nullable', 'numeric', 'min:0'],
            'auto_confirm' => ['nullable', 'string', Rule::in(['never', 'always', 'receivable', 'payable'])],
            'available_pdv' => ['boolean'],
            'generates_bank_slip' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function paymentMethodMessages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function paymentMethodAttributes(): array
    {
        return [
            'name' => 'nome',
            'type' => 'tipo',
            'financial_account_id' => 'conta padrão',
            'scope' => 'uso',
            'max_installments' => 'máximo de parcelas',
            'installment_interval_days' => 'intervalo entre parcelas',
            'first_installment_offset_days' => 'prazo da primeira parcela',
            'bank_fee' => 'tarifa bancária',
            'operator_fee_percent' => 'taxa da operadora',
            'late_fee_percent' => 'multa',
            'interest_percent' => 'juros',
            'auto_confirm' => 'confirmação automática',
        ];
    }
}
