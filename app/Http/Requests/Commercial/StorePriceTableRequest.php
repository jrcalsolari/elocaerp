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
                Rule::unique('price_tables', 'name')->ignore($this->route('priceTable')),
            ],
            'purpose' => ['required', Rule::enum(PriceTablePurpose::class)],
            'currency' => ['nullable', 'string', 'size:3'],
            'active' => ['boolean'],
            'is_default' => ['boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'period_brackets' => [
                Rule::requiredIf($isRental),
                'nullable',
                'array',
                'min:1',
            ],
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
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_brackets.required' => 'Informe ao menos uma faixa de dias para tabela de locação.',
            'period_brackets.min' => 'Informe ao menos uma faixa de dias para tabela de locação.',
        ];
    }
}
