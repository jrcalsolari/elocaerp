<?php

namespace App\Http\Requests\Asset;

use App\Enums\AssetCondition;
use App\Rules\UniqueAssetTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class BaseAssetRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(?string $assetId = null): array
    {
        $productId = $this->route('product')?->id
            ?? $this->route('asset')?->product_id
            ?? $this->input('product_id');

        return [
            'asset_type_id' => ['required', 'exists:asset_types,id'],
            'serial_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('assets', 'serial_number')->where(
                    fn ($query) => $query->where('product_id', $productId),
                )->ignore($assetId),
            ],
            'asset_tag' => ['nullable', 'string', 'max:50', new UniqueAssetTag($assetId)],
            'status' => ['nullable', 'string', 'max:50'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'manufactured_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'purchased_at' => ['nullable', 'date'],
            'purchase_value' => ['nullable', 'numeric', 'min:0'],
            'supplier_id' => ['nullable', 'exists:partners,id'],
            'entry_invoice' => ['nullable', 'string', 'max:60'],
            'in_service_at' => ['nullable', 'date'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            'warranty_until' => ['nullable', 'date'],
            'indemnity_value' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['nullable', Rule::enum(AssetCondition::class)],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'location_notes' => ['nullable', 'string', 'max:255'],
            'responsible_user_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string'],
            'type_attributes' => ['nullable', 'array'],
            'custom_fields' => ['nullable', 'array'],
            'is_company_owned' => ['sometimes', 'boolean'],
            'field_fleet_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function sharedMessages(): array
    {
        return [
            'asset_type_id.required' => 'Selecione o tipo de bem.',
            'serial_number.required' => 'O número de série é obrigatório.',
            'serial_number.unique' => 'Este número de série já está cadastrado neste produto.',
        ];
    }
}
