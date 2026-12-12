<?php

namespace App\Http\Requests\Fiscal;

use Illuminate\Foundation\Http\FormRequest;

class StoreOperationNatureRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'pattern' => ['nullable', 'string', 'max:30'],
            'direction' => ['nullable', 'string', 'max:10'],
            'tax_group_id' => ['nullable', 'exists:tax_groups,id'],
            'cfop_internal' => ['nullable', 'string', 'max:10'],
            'cfop_interstate' => ['nullable', 'string', 'max:10'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome da natureza de operação é obrigatório.',
            'tax_group_id.exists' => 'Grupo tributário inválido.',
        ];
    }
}
