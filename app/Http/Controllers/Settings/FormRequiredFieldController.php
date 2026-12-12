<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateFormRequiredFieldsRequest;
use App\Services\Form\FormRequiredFieldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormRequiredFieldController extends Controller
{
    public function index(Request $request, FormRequiredFieldService $service): Response
    {
        $entityType = $request->query('entity', EntityType::Partner->value);
        $scopeValue = $request->query('scope', FormRequiredScope::Generic->value);

        $entity = EntityType::from($entityType);
        $scope = $this->resolveScope($entity, $scopeValue);

        return Inertia::render('Settings/FormRequiredFields/Index', [
            'entityType' => $entity->value,
            'scope' => $scope->value,
            'partnerScopes' => FormRequiredScope::partnerOptions(),
            'financialTitleScopes' => FormRequiredScope::financialTitleOptions(),
            'commercialDocumentScopes' => FormRequiredScope::commercialDocumentOptions(),
            'fields' => $service->catalog($entity, $scope),
        ]);
    }

    public function update(UpdateFormRequiredFieldsRequest $request, FormRequiredFieldService $service): RedirectResponse
    {
        $validated = $request->validated();
        $entity = EntityType::from($validated['entity_type']);
        $scope = $this->resolveScope($entity, $validated['scope']);

        $service->sync(
            $entity,
            $scope,
            $validated['fields'] ?? [],
        );

        return redirect()
            ->route('settings.form-required-fields.index', [
                'entity' => $entity->value,
                'scope' => $scope->value,
            ])
            ->with('success', 'Campos obrigatórios atualizados com sucesso.');
    }

    private function resolveScope(EntityType $entity, string $scopeValue): FormRequiredScope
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
}
