<?php

namespace App\Http\Requests\Fiscal;

use App\Http\Requests\Fiscal\Concerns\ValidatesTaxGroupRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxGroupRulesRequest extends FormRequest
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
        return $this->taxGroupRulesRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->taxGroupRulesMessages();
    }
}
