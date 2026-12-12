<?php

namespace App\Http\Controllers\Settings\Concerns;

use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

trait RendersLookupIndex
{
    use ResolvesListModalProps;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<int, array{key: string, label: string, required?: bool}>  $fields
     * @param  array{store: string, update: string, destroy?: string, bulkDestroy?: string}  $routes
     * @param  list<string>  $sortable
     */
    protected function renderLookupIndex(
        Request $request,
        SimpleFieldQlService $tql,
        string $modelClass,
        string $title,
        string $entityLabel,
        array $fields,
        array $routes,
        array $sortable = ['code', 'name', 'active', 'created_at'],
        ?string $exportRegistryKey = null,
    ): Response {
        $tqlFields = AppliesEntityListFilters::lookupFieldDefinitions($fields);
        $searchColumns = collect($fields)->pluck('key')->all();

        $query = $modelClass::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $tqlFields, $tql, $searchColumns);

        return Inertia::render('Settings/Lookup/Index', [
            'title' => $title,
            'entityLabel' => $entityLabel,
            'items' => ListQuery::paginate($query, $request, $sortable, 'name', 'asc'),
            'filters' => ListQuery::filters($request, $filterValues),
            'fields' => $fields,
            'routes' => $routes,
            'tqlSchema' => SimpleFieldQlSchema::build($tqlFields),
            'fieldLabels' => AppliesEntityListFilters::lookupFieldLabels($fields),
            'modalProps' => $this->resolveListModalProps(
                $request,
                $modelClass,
                fn () => ['fields' => $fields, 'routes' => $routes, 'record' => null],
                fn (Model $record) => ['fields' => $fields, 'routes' => $routes, 'record' => $record],
            ),
            'exportConfig' => $exportRegistryKey
                ? CatalogListExportPresenter::config($exportRegistryKey)
                : null,
        ]);
    }
}
