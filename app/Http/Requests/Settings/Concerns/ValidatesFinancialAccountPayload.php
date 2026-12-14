<?php

namespace App\Http\Requests\Settings\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesFinancialAccountPayload
{
    /**
     * @return array<string, mixed>
     */
    protected function financialAccountRules(?string $ignoreId = null, bool $nameRequired = true): array
    {
        $unique = Rule::unique('financial_accounts', 'name');

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        return [
            'name' => [$nameRequired ? 'required' : 'sometimes', 'string', 'max:255', $unique],
            'type' => ['nullable', 'string', 'max:30', Rule::in(['bank', 'cash', 'investment'])],
            'bank_code' => ['nullable', 'string', 'max:10'],
            'agency' => ['nullable', 'string', 'max:20'],
            'agency_digit' => ['nullable', 'string', 'max:2'],
            'account_number' => ['nullable', 'string', 'max:30'],
            'account_digit' => ['nullable', 'string', 'max:2'],
            'wallet' => ['nullable', 'string', 'max:10'],
            'wallet_variation' => ['nullable', 'string', 'max:10'],
            'convenio' => ['nullable', 'string', 'max:20'],
            'beneficiary_code' => ['nullable', 'string', 'max:20'],
            'client_code' => ['nullable', 'string', 'max:20'],
            'transmission_code' => ['nullable', 'string', 'max:20'],
            'posto' => ['nullable', 'string', 'max:10'],
            'ios' => ['nullable', 'string', 'max:5'],
            'cnab_layout' => ['nullable', 'string', Rule::in(['240', '400'])],
            'next_our_number' => ['nullable', 'integer', 'min:1'],
            'next_remittance_number' => ['nullable', 'integer', 'min:1'],
            'default_instructions' => ['nullable', 'array'],
            'cnab_enabled' => ['boolean'],
            'active' => ['boolean'],
        ];
    }

    /**
     * Nomes legíveis nas mensagens de validação (QA2-X-006: "código do banco", não "bank code").
     *
     * @return array<string, string>
     */
    protected function financialAccountAttributes(): array
    {
        return [
            'name' => 'nome',
            'type' => 'tipo',
            'bank_code' => 'código do banco',
            'agency' => 'agência',
            'agency_digit' => 'dígito da agência',
            'account_number' => 'número da conta',
            'account_digit' => 'dígito da conta',
            'wallet' => 'carteira',
            'wallet_variation' => 'variação da carteira',
            'convenio' => 'convênio',
            'beneficiary_code' => 'código do beneficiário',
            'client_code' => 'código do cliente',
            'transmission_code' => 'código de transmissão',
            'posto' => 'posto',
            'ios' => 'IOS',
            'cnab_layout' => 'layout CNAB',
            'next_our_number' => 'próximo nosso número',
            'next_remittance_number' => 'próximo número de remessa',
            'default_instructions' => 'instruções padrão',
        ];
    }
}
