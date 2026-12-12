<?php

namespace App\Support\Http;

use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class TqlListProps
{
    /**
     * @param  array<string, array{column: string, kind: string, values?: array, hasSlug?: bool}>  $fields
     * @param  array<string, string>  $labels
     * @param  list<string>  $searchColumns
     * @param  list<string>  $digitSearchColumns
     * @return array{tqlSchema: array, fieldLabels: array<string, string>, filterValues: array{search: string, tql: string}}
     */
    public static function build(
        Builder $query,
        Request $request,
        SimpleFieldQlService $tql,
        array $fields,
        array $labels,
        array $searchColumns = [],
        array $digitSearchColumns = [],
    ): array {
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, $searchColumns, $digitSearchColumns);

        return [
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $labels,
            'filterValues' => $filterValues,
        ];
    }
}
