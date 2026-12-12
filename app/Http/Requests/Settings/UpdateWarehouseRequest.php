<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesFieldBackpackWarehouse;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWarehouseRequest extends FormRequest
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
            'branch_id' => ['sometimes', 'required', 'exists:branches,id'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('warehouses', 'code')->ignore($warehouse),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['boolean'],
        ], $this->fieldBackpackWarehouseRules($warehouse?->id));
    }

    public function withValidator(Validator $validator): void
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        $this->withFieldBackpackWarehouseValidator($validator, $warehouse);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Já existe depósito cadastrado com este código.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge([
            'branch_id' => 'filial',
            'code' => 'código',
            'name' => 'nome',
        ], $this->fieldBackpackWarehouseAttributes());
    }
}
