<?php

namespace App\Http\Requests\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Support\Form\FormFieldDefaultCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFormFieldDefaultsRequest extends FormRequest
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
        $entity = EntityType::tryFrom((string) $this->input('entity_type'));
        $scopeValue = (string) $this->input('scope');
        $scope = $entity === EntityType::Partner
            ? (FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Generic)
            : FormRequiredScope::Generic;

        $allowedKeys = $entity
            ? app(FormFieldDefaultCatalog::class)->fieldKeys($entity, $scope)
            : [];

        $allowedAudiences = ['*'];
        if ($entity === EntityType::Partner) {
            $allowedAudiences = array_merge(
                ['*'],
                collect(app(FormFieldDefaultCatalog::class)->audiencesFor($entity, $scope))
                    ->pluck('value')
                    ->all(),
            );
        }

        return [
            'entity_type' => ['required', Rule::enum(EntityType::class)],
            'scope' => [
                'required',
                'string',
                Rule::in(collect(FormRequiredScope::partnerOptions())->pluck('value')->all()),
            ],
            'entries' => ['nullable', 'array'],
            'entries.*.field_key' => ['required', 'string', Rule::in($allowedKeys)],
            'entries.*.audience' => ['required', 'string', Rule::in($allowedAudiences)],
            'entries.*.value' => ['nullable'],
        ];
    }
}
