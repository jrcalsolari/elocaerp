<?php

namespace App\Http\Requests\Settings;

use App\Support\Onboarding\CompanyModuleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyModulesRequest extends FormRequest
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
            'modules' => ['required', 'array'],
            'modules.*' => ['string', Rule::in(CompanyModuleCatalog::allModuleKeys())],
            'warehouse_name' => ['nullable', 'string', 'max:255'],
            'municipal_registration' => ['nullable', 'string', 'max:30'],
            'csc' => ['nullable', 'string', 'max:100'],
            'csc_id' => ['nullable', 'string', 'max:10'],
        ];
    }
}
