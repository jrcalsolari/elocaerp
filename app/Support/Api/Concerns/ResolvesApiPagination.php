<?php

namespace App\Support\Api\Concerns;

use App\Support\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait ResolvesApiPagination
{
    protected function apiPerPage(Request $request, int $default = 15, int $max = 100): int
    {
        return min((int) $request->integer('per_page', $default), $max);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function applySearchFilter(mixed $query, ?string $q, array $columns): void
    {
        $term = trim((string) $q);

        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function ($inner) use ($like, $columns) {
            foreach ($columns as $column) {
                $inner->orWhere($column, 'like', $like);
            }
        });
    }

    /**
     * @param  list<string>  $sortable
     */
    protected function applyApiListSort(
        Request $request,
        Builder $query,
        array $sortable,
        string $defaultSort = 'created_at',
        string $defaultDirection = 'desc',
    ): void {
        ListQuery::applySort($query, $request, $sortable, $defaultSort, $defaultDirection);
    }
}
