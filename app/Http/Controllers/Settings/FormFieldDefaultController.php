<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateFormFieldDefaultsRequest;
use App\Services\Form\FormFieldDefaultService;
use App\Support\Form\FormFieldDefaultCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormFieldDefaultController extends Controller
{
    public function index(Request $request, FormFieldDefaultService $service): Response
    {
        $entityType = $request->query('entity', EntityType::Partner->value);
        $scopeValue = $request->query('scope', FormRequiredScope::Generic->value);

        $entity = EntityType::from($entityType);
        $scope = $this->resolveScope($entity, $scopeValue);

        return Inertia::render('Settings/FormFieldDefaults/Index', [
            'entityType' => $entity->value,
            'scope' => $scope->value,
            'partnerScopes' => FormRequiredScope::partnerOptions(),
            'fields' => $service->catalog($entity, $scope),
            'lookupOptions' => $service->lookupOptions(),
            'audiences' => $entity === EntityType::Partner
                ? app(FormFieldDefaultCatalog::class)->audiencesFor($entity, $scope)
                : [],
        ]);
    }

    public function update(UpdateFormFieldDefaultsRequest $request, FormFieldDefaultService $service): RedirectResponse
    {
        $validated = $request->validated();
        $entity = EntityType::from($validated['entity_type']);
        $scope = $this->resolveScope($entity, $validated['scope']);

        $service->sync(
            $entity,
            $scope,
            $validated['entries'] ?? [],
        );

        return redirect()
            ->route('settings.form-field-defaults.index', [
                'entity' => $entity->value,
                'scope' => $scope->value,
            ])
            ->with('success', 'Valores padrão atualizados com sucesso.');
    }

    private function resolveScope(EntityType $entity, string $scopeValue): FormRequiredScope
    {
        if ($entity !== EntityType::Partner) {
            return FormRequiredScope::Generic;
        }

        return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Generic;
    }
}
