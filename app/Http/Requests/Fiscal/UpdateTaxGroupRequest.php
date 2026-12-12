<?php

namespace App\Http\Requests\Fiscal;

use App\Http\Requests\Fiscal\Concerns\ValidatesTaxGroupRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxGroupRequest extends FormRequest
{
    use ValidatesTaxGroupRules;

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
            'is_default' => ['boolean'],
            'description' => ['nullable', 'string'],
            'active' => ['boolean'],
            ...$this->taxGroupRulesRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome do grupo tributário é obrigatório.',
            ...$this->taxGroupRulesMessages(),
        ];
    }
}
