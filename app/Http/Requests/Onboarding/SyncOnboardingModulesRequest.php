<?php

namespace App\Http\Requests\Onboarding;

use App\Support\Onboarding\CompanyModuleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncOnboardingModulesRequest extends FormRequest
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
        ];
    }
}
