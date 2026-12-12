<?php

namespace App\Http\Requests\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCustomFieldRequest extends FormRequest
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
        $entityType = EntityType::tryFrom((string) $this->input('entity_type'));

        return [
            'entity_type' => ['required', Rule::enum(EntityType::class)],
            'scope' => $this->scopeRules($entityType),
            'key' => [
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('custom_field_definitions', 'key')
                    ->where('entity_type', $this->input('entity_type'))
                    ->where('scope', $this->input('scope')),
            ],
            'label' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', 'max:30'],
            'group' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'active' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $entityType = EntityType::tryFrom((string) $this->input('entity_type'));
            $scope = FormRequiredScope::tryFrom((string) $this->input('scope'));

            if ($entityType === null || $scope === null) {
                return;
            }

            if ($entityType === EntityType::Partner && ! $this->isPartnerScope($scope)) {
                $validator->errors()->add('scope', 'Escopo inválido para parceiro.');
            }

            if ($entityType === EntityType::FinancialTitle && ! $this->isFinancialTitleScope($scope)) {
                $validator->errors()->add('scope', 'Escopo inválido para título financeiro.');
            }
        });
    }

    /**
     * @return array<int, mixed>
     */
    private function scopeRules(?EntityType $entityType): array
    {
        if ($entityType === EntityType::Partner) {
            return ['required', Rule::enum(FormRequiredScope::class)];
        }

        if ($entityType === EntityType::FinancialTitle) {
            return ['required', Rule::in([
                FormRequiredScope::Receivable->value,
                FormRequiredScope::Payable->value,
            ])];
        }

        return ['nullable', 'prohibited'];
    }

    private function isPartnerScope(FormRequiredScope $scope): bool
    {
        if ($scope === FormRequiredScope::Generic) {
            return true;
        }

        return in_array($scope->value, array_column(FormRequiredScope::partnerOptions(), 'value'), true);
    }

    private function isFinancialTitleScope(FormRequiredScope $scope): bool
    {
        return in_array($scope, [FormRequiredScope::Receivable, FormRequiredScope::Payable], true);
    }
}
