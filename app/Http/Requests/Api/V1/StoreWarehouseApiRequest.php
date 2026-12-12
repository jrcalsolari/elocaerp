<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Settings\Concerns\ValidatesFieldBackpackWarehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWarehouseApiRequest extends FormRequest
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
            'branch_id' => ['required', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('warehouses', 'code')],
            'active' => ['sometimes', 'boolean'],
        ], $this->fieldBackpackWarehouseRules());
    }

    public function withValidator(Validator $validator): void
    {
        $this->withFieldBackpackWarehouseValidator($validator);
    }
}
