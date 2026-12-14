<?php

namespace App\Http\Requests\Commercial;

use App\Enums\PriceTablePurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePriceTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $purpose = $this->input('purpose', PriceTablePurpose::Sale->value);
        $isRental = $purpose === PriceTablePurpose::Rental->value;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('price_tables', 'name')
                    ->ignore($this->route('priceTable'))
                    ->whereNull('deleted_at'),
            ],
            'purpose' => ['required', Rule::enum(PriceTablePurpose::class)],
            'currency' => ['nullable', 'string', 'size:3'],
            'active' => ['boolean'],
            'is_default' => ['boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'period_brackets' => $isRental
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'period_brackets.*' => ['integer', 'min:1', 'max:3650'],
            'items' => ['nullable', 'array'],
            'items.*.id' => ['nullable', 'uuid', 'exists:price_table_items,id'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.min_quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'items.*.periods' => ['nullable', 'array'],
            'items.*.periods.*.up_to_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'items.*.periods.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Tabela de venda não tem faixas de período: o form envia `period_brackets: []` e isso não pode bloquear o salvar.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('purpose', PriceTablePurpose::Sale->value) !== PriceTablePurpose::Rental->value) {
            $this->merge(['period_brackets' => null]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_brackets.required' => 'Informe ao menos uma faixa de dias para tabela de locação.',
            'period_brackets.min' => 'Informe ao menos uma faixa de dias para tabela de locação.',
            'period_brackets.*.integer' => 'A faixa de período deve ser um número inteiro de dias (ex.: 7, 15, 30).',
            'period_brackets.*.min' => 'A faixa de período deve ter pelo menos 1 dia.',
            'items.*.periods.*.up_to_days.integer' => 'A faixa de período deve ser um número inteiro de dias (ex.: 7, 15, 30).',
            'valid_until.after_or_equal' => 'Válida até deve ser igual ou posterior a Válida de.',
            'items.*.unit_price.min' => 'O preço não pode ser negativo.',
            'items.*.periods.*.unit_price.min' => 'O preço não pode ser negativo.',
            'items.*.min_quantity.min' => 'A quantidade mínima deve ser maior que zero.',
            'name.unique' => 'Já existe uma tabela de preço com este nome.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'purpose' => 'tipo',
            'currency' => 'moeda',
            'valid_from' => 'Válida de',
            'valid_until' => 'Válida até',
            'period_brackets' => 'faixas de período',
            'period_brackets.*' => 'faixa de período',
            'items' => 'produtos',
            'items.*.product_id' => 'produto',
            'items.*.unit_price' => 'preço',
            'items.*.min_quantity' => 'quantidade mínima',
            'items.*.periods.*.up_to_days' => 'faixa de período',
            'items.*.periods.*.unit_price' => 'preço da faixa',
        ];
    }
}
