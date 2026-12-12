<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesFieldBackpackWarehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWarehouseRequest extends FormRequest
{
    use ValidatesFieldBackpackWarehouse;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareFieldBackpackWarehouse();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'branch_id' => ['required', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:20', Rule::unique('warehouses', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'active' => ['boolean'],
        ], $this->fieldBackpackWarehouseRules());
    }

    public function withValidator(Validator $validator): void
    {
        $this->withFieldBackpackWarehouseValidator($validator);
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
