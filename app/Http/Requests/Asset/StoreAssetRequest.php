<?php

namespace App\Http\Requests\Asset;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;

class StoreAssetRequest extends BaseAssetRequest
{
    use MergesTenantRequiredFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->mergeTenantRequiredFields(
            $this->sharedRules(),
            EntityType::Asset,
            FormRequiredScope::Asset,
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->sharedMessages();
    }
}
