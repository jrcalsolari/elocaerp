<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EntityType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreStatusDefinitionRequest;
use App\Http\Requests\Settings\UpdateStatusDefinitionRequest;
use App\Models\StatusDefinition;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\StatusDefinitionTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatusDefinitionController extends Controller
{
    use ExportsCatalogList;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = StatusDefinitionTqlFields::definitions();
        $entityTypes = collect(EntityType::cases())->map(fn (EntityType $type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ]);

        $query = StatusDefinition::query();
        $query->search($request->input('search'));
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, []);
        $moduleCounts = $this->moduleCounts($query);

        $entityType = EntityType::tryFrom((string) $request->input('entity_type', ''));
        if ($entityType) {
            $query->where('entity_type', $entityType);
        }

        $nextSortOrder = StatusDefinition::query()->max('sort_order');

        ListQuery::applySort(
            $query,
            $request,
            ['entity_type', 'key', 'label', 'sort_order', 'is_active', 'created_at'],
            'entity_type',
            'asc',
        );
        $query->orderBy('sort_order');

        return Inertia::render('Settings/Statuses/Index', [
            'entityTypes' => $entityTypes,
            'moduleCounts' => $moduleCounts,
            'statuses' => $query
                ->paginate(ListQuery::resolvePerPage($request))
                ->withQueryString(),
            'filters' => ListQuery::filters($request, [
                ...$filterValues,
                'entity_type' => $entityType?->value,
            ]),
            'defaultSortOrder' => ($nextSortOrder ?? 0) + 1,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => StatusDefinitionTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('statuses'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                StatusDefinition::class,
                fn () => [
                    'record' => null,
                    'entityTypes' => $entityTypes,
                    'defaultSortOrder' => ($nextSortOrder ?? 0) + 1,
                ],
                fn (StatusDefinition $statusDefinition) => [
                    'record' => $statusDefinition,
                    'entityTypes' => $entityTypes,
                ],
            ),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function moduleCounts(Builder $query): array
    {
        return (clone $query)
            ->reorder()
            ->select('entity_type')
            ->selectRaw('count(*) as aggregate')
            ->groupBy('entity_type')
            ->get()
            ->mapWithKeys(function (StatusDefinition $row) {
                $type = $row->entity_type instanceof EntityType
                    ? $row->entity_type->value
                    : (string) $row->entity_type;

                return [$type => (int) $row->aggregate];
            })
            ->all();
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'statuses');
    }

    public function store(StoreStatusDefinitionRequest $request): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            StatusDefinition::query()
                ->where('entity_type', $request->input('entity_type'))
                ->update(['is_default' => false]);
        }

        StatusDefinition::query()->create($request->validated());

        return back()->with('success', 'Situação criada.');
    }

    public function update(UpdateStatusDefinitionRequest $request, StatusDefinition $statusDefinition): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            StatusDefinition::query()
                ->where('entity_type', $statusDefinition->entity_type)
                ->where('id', '!=', $statusDefinition->id)
                ->update(['is_default' => false]);
        }

        $statusDefinition->update($request->validated());

        return back()->with('success', 'Situação atualizada.');
    }

    public function destroy(StatusDefinition $statusDefinition): RedirectResponse
    {
        return $this->deleteModel($statusDefinition, 'Situação removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, StatusDefinition::class, 'Situações removidas.');
    }
}
