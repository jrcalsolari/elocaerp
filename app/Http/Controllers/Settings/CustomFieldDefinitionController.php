<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreCustomFieldRequest;
use App\Http\Requests\Settings\UpdateCustomFieldRequest;
use App\Models\CustomFieldDefinition;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\CustomFieldDefinitionTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomFieldDefinitionController extends Controller
{
    use ExportsCatalogList;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    private const FIELD_TYPES = [
        ['value' => 'text', 'label' => 'Texto'],
        ['value' => 'number', 'label' => 'Número'],
        ['value' => 'currency', 'label' => 'Moeda'],
        ['value' => 'date', 'label' => 'Data'],
        ['value' => 'boolean', 'label' => 'Sim/Não'],
        ['value' => 'select', 'label' => 'Lista'],
        ['value' => 'textarea', 'label' => 'Texto longo'],
    ];

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = CustomFieldDefinitionTqlFields::definitions();

        $entityTypes = collect(EntityType::cases())->map(fn (EntityType $type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ]);

        $partnerScopes = FormRequiredScope::partnerOptions();
        $financialTitleScopes = FormRequiredScope::financialTitleOptions();
        $scopeOptions = collect(array_merge($partnerScopes, $financialTitleScopes))
            ->unique('value')
            ->values();

        $query = CustomFieldDefinition::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['key', 'label', 'group']);

        $nextSortOrder = CustomFieldDefinition::query()->max('sort_order');

        return Inertia::render('Settings/CustomFields/Index', [
            'entityTypes' => $entityTypes,
            'fieldTypes' => self::FIELD_TYPES,
            'partnerScopes' => $partnerScopes,
            'financialTitleScopes' => $financialTitleScopes,
            'fields' => ListQuery::paginate(
                $query,
                $request,
                ['entity_type', 'scope', 'key', 'label', 'type', 'sort_order', 'active', 'created_at'],
                'entity_type',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'defaultSortOrder' => ($nextSortOrder ?? 0) + 1,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => CustomFieldDefinitionTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('custom-fields'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                CustomFieldDefinition::class,
                fn () => [
                    'record' => null,
                    'entityTypes' => $entityTypes,
                    'fieldTypes' => self::FIELD_TYPES,
                    'partnerScopes' => $partnerScopes,
                    'financialTitleScopes' => $financialTitleScopes,
                    'defaultSortOrder' => ($nextSortOrder ?? 0) + 1,
                ],
                fn (CustomFieldDefinition $customFieldDefinition) => [
                    'record' => $customFieldDefinition,
                    'entityTypes' => $entityTypes,
                    'fieldTypes' => self::FIELD_TYPES,
                    'partnerScopes' => $partnerScopes,
                    'financialTitleScopes' => $financialTitleScopes,
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'custom-fields');
    }

    public function store(StoreCustomFieldRequest $request): RedirectResponse
    {
        CustomFieldDefinition::query()->create($request->validated());

        return back()->with('success', 'Campo extra criado.');
    }

    public function update(UpdateCustomFieldRequest $request, CustomFieldDefinition $customFieldDefinition): RedirectResponse
    {
        $customFieldDefinition->update($request->validated());

        return back()->with('success', 'Campo extra atualizado.');
    }

    public function destroy(CustomFieldDefinition $customFieldDefinition): RedirectResponse
    {
        return $this->deleteModel($customFieldDefinition, 'Campo extra removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, CustomFieldDefinition::class, 'Campos extras removidos.');
    }
}
