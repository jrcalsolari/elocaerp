<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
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
        return [
            'product_id' => ['required', 'exists:products,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
            'quantity' => [
                'required',
                'numeric',
                Rule::when($this->filled('direction'), ['gt:0']),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Selecione um produto.',
            'product_id.exists' => 'Produto inválido.',
            'warehouse_id.required' => 'Selecione um depósito.',
            'warehouse_id.exists' => 'Depósito inválido.',
            'direction.in' => 'Tipo de ajuste inválido.',
            'quantity.required' => 'Informe a quantidade do ajuste.',
            'quantity.numeric' => 'A quantidade deve ser numérica.',
            'quantity.gt' => 'Informe uma quantidade positiva.',
        ];
    }
}
