<?php

namespace App\Http\Requests\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Services\Form\FormRequiredFieldService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFormRequiredFieldsRequest extends FormRequest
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

        $scope = $this->resolveScope($entity, $scopeValue);
        $allowedScopes = $this->allowedScopes($entity);

        $configurableKeys = $entity
            ? app(FormRequiredFieldService::class)->catalog($entity, $scope)
            : [];

        $allowedFieldKeys = collect($configurableKeys)
            ->filter(fn (array $field) => $field['configurable'])
            ->pluck('key')
            ->all();

        return [
            'entity_type' => ['required', Rule::enum(EntityType::class)],
            'scope' => [
                'required',
                'string',
                Rule::in($allowedScopes),
            ],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['string', Rule::in($allowedFieldKeys)],
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedScopes(?EntityType $entity): array
    {
        if ($entity === null) {
            return [];
        }

        return match ($entity) {
            EntityType::Product => [FormRequiredScope::Product->value],
            EntityType::Asset => [FormRequiredScope::Asset->value],
            EntityType::FinancialTitle => collect(FormRequiredScope::financialTitleOptions())
                ->pluck('value')
                ->all(),
            EntityType::CommercialDocument => collect(FormRequiredScope::commercialDocumentOptions())
                ->pluck('value')
                ->all(),
            EntityType::Shipment => [FormRequiredScope::Shipment->value],
            EntityType::StockReturn => [FormRequiredScope::StockReturn->value],
            EntityType::Inspection => [FormRequiredScope::Inspection->value],
            EntityType::Ticket => [FormRequiredScope::Ticket->value],
            default => collect(FormRequiredScope::partnerOptions())
                ->pluck('value')
                ->all(),
        };
    }

    private function resolveScope(?EntityType $entity, string $scopeValue): FormRequiredScope
    {
        if ($entity === EntityType::Product) {
            return FormRequiredScope::Product;
        }

        if ($entity === EntityType::Asset) {
            return FormRequiredScope::Asset;
        }

        if ($entity === EntityType::FinancialTitle) {
            return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Receivable;
        }

        if ($entity === EntityType::CommercialDocument) {
            return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Quotation;
        }

        if ($entity === EntityType::Shipment) {
            return FormRequiredScope::Shipment;
        }

        if ($entity === EntityType::StockReturn) {
            return FormRequiredScope::StockReturn;
        }

        if ($entity === EntityType::Inspection) {
            return FormRequiredScope::Inspection;
        }

        if ($entity === EntityType::Ticket) {
            return FormRequiredScope::Ticket;
        }

        return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Generic;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fields.*.in' => 'Um ou mais campos selecionados não podem ser configurados.',
        ];
    }
}
