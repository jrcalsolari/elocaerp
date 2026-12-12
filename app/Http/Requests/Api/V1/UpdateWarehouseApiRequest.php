<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Settings\Concerns\ValidatesFieldBackpackWarehouse;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWarehouseApiRequest extends FormRequest
{
    use ValidatesFieldBackpackWarehouse;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_field_backpack')) {
            $this->prepareFieldBackpackWarehouse();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        return array_merge([
            'branch_id' => ['sometimes', 'uuid', 'exists:branches,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('warehouses', 'code')->ignore($warehouse)],
            'active' => ['sometimes', 'boolean'],
        ], $this->fieldBackpackWarehouseRules($warehouse?->id));
    }

    public function withValidator(Validator $validator): void
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        $this->withFieldBackpackWarehouseValidator($validator, $warehouse);
    }
}
