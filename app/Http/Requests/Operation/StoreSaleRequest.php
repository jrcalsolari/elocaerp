<?php

namespace App\Http\Requests\Operation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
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
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'due_at' => ['nullable', 'date'],
            'price_table_id' => ['nullable', 'exists:price_tables,id'],
            'issue_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'payment_terms' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.asset_id' => ['nullable', 'exists:assets,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'partner_id' => ['required', 'exists:partners,id'],
            'salesperson_id' => [
                'nullable',
                Rule::exists('partners', 'id')->where('is_representative', true),
            ],
            'sales_channel_id' => ['nullable', 'exists:sales_channels,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'partner_id.required' => 'Selecione o cliente.',
            'items.required' => 'Adicione pelo menos um produto.',
            'items.min' => 'Adicione pelo menos um produto.',
            'items.*.product_id.required' => 'Selecione o produto.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'partner_id' => 'cliente',
            'items' => 'produtos',
            'items.*.product_id' => 'produto',
        ];
    }
}
