<?php

namespace App\Http\Requests\Operation;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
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
            'issue_date' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'carrier_id' => ['nullable', 'exists:partners,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'payment_terms' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'include_taxes_in_total' => ['nullable', 'boolean'],
            'payments' => ['nullable', 'array'],
            'payments.*.due_date' => ['nullable', 'date'],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.installment_number' => ['nullable', 'string', 'max:10'],
            'payments.*.payment_method' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.is_service' => ['boolean'],
            'items.*.fiscal' => ['nullable', 'array'],
            'items.*.fiscal.cfop' => ['nullable', 'string', 'size:4'],
            'items.*.fiscal.ncm' => ['nullable', 'string', 'max:10'],
            'items.*.fiscal.cst_icms' => ['nullable', 'string', 'max:10'],
            'items.*.fiscal.orig' => ['nullable', 'string', 'max:2'],
            'items.*.fiscal.taxes' => ['nullable', 'array'],
            'items.*.fiscal.taxes.*.tax_code' => ['nullable', 'string', 'max:10'],
            'items.*.fiscal.taxes.*.base_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.fiscal.taxes.*.rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.fiscal.taxes.*.amount' => ['nullable', 'numeric', 'min:0'],
            'nfe_number' => ['nullable', 'string', 'max:20'],
            'nfe_series' => ['nullable', 'string', 'max:10'],
            'nfe_access_key' => ['nullable', 'string', 'size:44'],
            'partner_id' => ['nullable', 'exists:partners,id'],
        ];
    }
}
