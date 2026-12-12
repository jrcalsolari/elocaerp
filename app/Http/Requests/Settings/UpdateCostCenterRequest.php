<?php

namespace App\Http\Requests\Settings;

use App\Models\CostCenter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCostCenterRequest extends FormRequest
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
        /** @var CostCenter|null $costCenter */
        $costCenter = $this->route('costCenter');

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('cost_centers', 'code')->ignore($costCenter),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Já existe centro de custo cadastrado com este código.',
        ];
    }
}
