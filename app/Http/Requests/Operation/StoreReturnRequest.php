<?php

namespace App\Http\Requests\Operation;

use Illuminate\Foundation\Http\FormRequest;

class StoreReturnRequest extends FormRequest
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
            'commercial_document_id' => ['nullable', 'exists:commercial_documents,id'],
            'shipment_id' => ['nullable', 'exists:commercial_documents,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'returned_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.asset_id' => ['nullable', 'exists:assets,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.condition' => ['nullable', 'string', 'max:30'],
        ];
    }
}
