<?php

namespace App\Http\Requests\Operation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleReturnRequest extends FormRequest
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
            'source_sale_id' => ['required', 'exists:commercial_documents,id'],
            'pdv_session_id' => ['nullable', 'string', 'exists:pdv_cash_sessions,id'],
            'is_exchange' => ['required', 'boolean'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'issue_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'exists:commercial_document_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'exchange_items' => ['nullable', 'array'],
            'exchange_items.*.product_id' => ['required_with:exchange_items', 'exists:products,id'],
            'exchange_items.*.quantity' => ['required_with:exchange_items', 'numeric', 'min:0.0001'],
            'exchange_items.*.unit_price' => ['required_with:exchange_items', 'numeric', 'min:0'],
            'exchange_items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'exchange_items.*.description' => ['nullable', 'string', 'max:500'],
            'refund_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_terms' => ['nullable', 'string', Rule::in(['cash', 'installments'])],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'installments' => ['nullable', 'array'],
            'installments.*.due_date' => ['required_with:installments', 'date'],
            'installments.*.amount' => ['required_with:installments', 'numeric', 'min:0.01'],
            'installments.*.payment_method' => ['nullable', 'string', 'max:100'],
            'installments.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
