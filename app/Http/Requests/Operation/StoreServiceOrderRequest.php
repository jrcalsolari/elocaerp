<?php

namespace App\Http\Requests\Operation;

use App\Enums\ServiceOrderMaintenanceType;
use App\Enums\ServiceOrderPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function prepareForValidation(): void
    {
        if (! filled($this->input('due_at'))) {
            $this->merge([
                'due_at' => now()->addDays(7)->format('Y-m-d H:i:s'),
            ]);
        }
    }

    public function rules(): array
    {
        return $this->sharedRules();
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(): array
    {
        return [
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'sales_channel_id' => ['nullable', 'exists:sales_channels,id'],
            'issue_date' => ['nullable', 'date'],
            'entry_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:entry_at'],
            'status' => ['nullable', 'string', 'max:30'],
            'priority' => ['nullable', Rule::enum(ServiceOrderPriority::class)],
            'partner_id' => ['required', 'exists:partners,id'],
            'salesperson_id' => [
                'nullable',
                Rule::exists('partners', 'id')->where('is_representative', true),
            ],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => [
                Rule::exists('partners', 'id')->where('is_employee', true),
            ],
            'asset_id' => ['nullable', 'exists:assets,id'],
            'inspection_id' => ['nullable', 'exists:inspections,id'],
            'maintenance_type' => ['nullable', Rule::enum(ServiceOrderMaintenanceType::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'other_amount' => ['nullable', 'numeric', 'min:0'],
            'show_total_on_print' => ['nullable', 'boolean'],
            'inform_delivery_address' => ['nullable', 'boolean'],
            'delivery_address' => ['nullable', 'string', 'max:2000'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'exists:products,id'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.is_service' => ['nullable', 'boolean'],
            'equipments' => ['nullable', 'array', 'min:1'],
            'equipment_source' => ['nullable', 'string', Rule::in(['rental', 'stock', 'third_party', 'standalone'])],
            'rental_id' => ['nullable', 'uuid', 'exists:commercial_documents,id'],
            'equipments.*.name' => ['nullable', 'string', 'max:255'],
            'equipments.*.brand' => ['nullable', 'string', 'max:120'],
            'equipments.*.model' => ['nullable', 'string', 'max:120'],
            'equipments.*.serial' => ['nullable', 'string', 'max:120'],
            'equipments.*.conditions' => ['nullable', 'string', 'max:2000'],
            'equipments.*.defects' => ['nullable', 'string', 'max:2000'],
            'equipments.*.accessories' => ['nullable', 'string', 'max:2000'],
            'equipments.*.solution' => ['nullable', 'string', 'max:2000'],
            'equipments.*.report' => ['nullable', 'string', 'max:5000'],
            'equipments.*.terms' => ['nullable', 'string', 'max:2000'],
            'equipments.*.asset_id' => ['nullable', 'exists:assets,id'],
            'equipments.*.product_id' => ['nullable', 'exists:products,id'],
            'field_activity_type_id' => ['nullable', 'uuid', 'exists:field_activity_types,id'],
            'partner_address_id' => ['nullable', 'uuid', 'exists:partner_addresses,id'],
            'sla_policy_id' => ['nullable', 'uuid', 'exists:sla_policies,id'],
        ];
    }
}
