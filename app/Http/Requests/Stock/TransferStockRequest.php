<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

class TransferStockRequest extends FormRequest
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
            'from_warehouse_id' => ['required', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'exists:warehouses,id', 'different:from_warehouse_id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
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
            'from_warehouse_id.required' => 'Selecione o depósito de origem.',
            'to_warehouse_id.required' => 'Selecione o depósito de destino.',
            'to_warehouse_id.different' => 'Origem e destino devem ser diferentes.',
            'quantity.required' => 'Informe a quantidade.',
            'quantity.gt' => 'A quantidade deve ser maior que zero.',
        ];
    }
}
