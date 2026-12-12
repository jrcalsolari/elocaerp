<?php

namespace App\Http\Controllers\Field\Concerns;

use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait BuildsFieldListPage
{
    /**
     * @param  class-string  $tqlFieldsClass  Class with definitions() and labels()
     * @param  list<string>  $sortColumns
     * @param  array<string, mixed>  $extraFilters
     * @return array{tqlSchema: array, fieldLabels: array<string, string>, filters: array<string, mixed>}
     */
    protected function fieldListPageProps(
        Builder $query,
        Request $request,
        SimpleFieldQlService $tql,
        string $tqlFieldsClass,
        array $searchColumns = [],
        array $digitSearchColumns = [],
        array $extraFilters = [],
        ?array $fieldDefinitions = null,
    ): array {
        $fields = $fieldDefinitions ?? $tqlFieldsClass::definitions();
        $labels = $tqlFieldsClass::labels();

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            $labels,
            $searchColumns,
            $digitSearchColumns,
        );

        return [
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], $extraFilters)),
        ];
    }
}
