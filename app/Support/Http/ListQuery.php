<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class ListQuery
{
    /**
     * @return list<int>
     */
    public static function perPageOptions(): array
    {
        /** @var list<int> $options */
        $options = config('gestaohub.list_per_page.options', [5, 10, 20, 50, 100]);

        return $options;
    }

    public static function defaultPerPage(): int
    {
        return (int) config('gestaohub.list_per_page.default', 10);
    }

    public static function resolvePerPage(Request $request, ?int $default = null): int
    {
        $default ??= self::defaultPerPage();
        $options = self::perPageOptions();
        $fallback = in_array($default, $options, true) ? $default : 10;
        $requested = $request->integer('per_page', $fallback);

        return in_array($requested, $options, true) ? $requested : $fallback;
    }

    /**
     * @param  list<string>  $sortable
     */
    public static function paginate(
        Builder $query,
        Request $request,
        array $sortable,
        string $defaultSort = 'created_at',
        string $defaultDirection = 'desc',
        ?int $perPage = null,
    ): LengthAwarePaginator {
        self::applySort($query, $request, $sortable, $defaultSort, $defaultDirection);

        return $query
            ->paginate(self::resolvePerPage($request, $perPage))
            ->withQueryString();
    }

    /**
     * @param  list<string>  $sortable
     */
    public static function applySort(
        Builder $query,
        Request $request,
        array $sortable,
        string $defaultSort = 'created_at',
        string $defaultDirection = 'desc',
    ): void {
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->lower()->toString() === 'asc' ? 'asc' : 'desc';

        if ($sort === '' || ! in_array($sort, $sortable, true)) {
            $sort = in_array($defaultSort, $sortable, true) ? $defaultSort : $sortable[0];
            $direction = $defaultDirection === 'asc' ? 'asc' : 'desc';
        }

        $query->orderBy($sort, $direction);
    }

    /**
     * Parâmetros de listagem enviados pelo formulário para o redirect
     * continuar na mesma busca, ordenação e página.
     *
     * @return array<string, scalar>
     */
    public static function redirectParameters(Request $request): array
    {
        $list = $request->input('_list', []);

        if (! is_array($list)) {
            return [];
        }

        $params = [];

        foreach (['search', 'tql', 'sort', 'direction', 'page', 'per_page'] as $key) {
            if (! array_key_exists($key, $list) || ! is_scalar($list[$key])) {
                continue;
            }

            $value = is_string($list[$key]) ? trim($list[$key]) : $list[$key];

            if ($value === '' || $value === null) {
                continue;
            }

            $params[$key] = $value;
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function filters(Request $request, array $extra = []): array
    {
        return array_merge([
            'sort' => $request->input('sort'),
            'direction' => $request->input('direction'),
            'page' => $request->integer('page', 1),
            'per_page' => self::resolvePerPage($request),
            'view' => KanbanListBuilder::view($request),
            'kanban_more' => $request->input('kanban_more'),
        ], $extra);
    }
}
