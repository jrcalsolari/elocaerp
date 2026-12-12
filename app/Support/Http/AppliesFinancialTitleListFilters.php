<?php

namespace App\Support\Http;

use App\Services\Tql\SimpleFieldQlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class AppliesFinancialTitleListFilters
{
    /**
     * @param  array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>  $fields
     * @param  list<string>  $searchColumns
     * @return array{search: string, tql: string, overdue: bool}
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $fields,
        SimpleFieldQlService $tql,
        array $searchColumns = [],
    ): array {
        $search = trim((string) $request->input('search', ''));
        $tqlQuery = trim((string) $request->input('tql', ''));
        $overdueFilter = self::extractOverdueFilter($tqlQuery);
        $cleanTql = self::stripOverdueFromTql($tqlQuery);

        if ($search !== '' && $searchColumns !== []) {
            $query->where(function (Builder $q) use ($search, $searchColumns) {
                foreach ($searchColumns as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        $tql->applySafely($query, $cleanTql, $fields);

        if ($overdueFilter) {
            $today = now()->toDateString();
            $query->whereIn('status', ['open', 'partial'])
                ->whereDate('due_date', '<', $today);
        }

        return [
            'search' => $search,
            'tql' => $tqlQuery,
            'overdue' => $overdueFilter,
        ];
    }

    private static function extractOverdueFilter(string $tqlQuery): bool
    {
        if ($tqlQuery === '') {
            return false;
        }

        return (bool) preg_match('/status\s*(=|IN)\s*[^)]*(?:Atrasado|overdue)/iu', $tqlQuery);
    }

    private static function stripOverdueFromTql(string $tqlQuery): string
    {
        if ($tqlQuery === '') {
            return '';
        }

        $clean = preg_replace(
            '/\s*(AND|OR)?\s*status\s*(=|IN)\s*(?:\([^)]*\)|"[^"]*"|\'[^\']*\'|\S+)[^)]*(?:Atrasado|overdue)[^)]*\)?/iu',
            '',
            $tqlQuery,
        );

        return trim((string) $clean);
    }
}
