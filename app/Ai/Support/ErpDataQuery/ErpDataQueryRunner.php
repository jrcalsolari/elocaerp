<?php

namespace App\Ai\Support\ErpDataQuery;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Executa a consulta compilada com teto de linhas e de tempo e devolve um resultado enxuto para a IA.
 */
final class ErpDataQueryRunner
{
    public function __construct(
        private readonly ErpDataQueryCompiler $compiler,
    ) {}

    /**
     * @param  array<string, mixed>  $spec
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, row_count: int, truncated: bool, applied: array<string, mixed>}
     */
    public function run(array $spec, User $user): array
    {
        $compiled = $this->compiler->compile($spec, $user);
        $limit = $compiled['limit'];

        try {
            $rows = $this->withTimeout(fn () => $compiled['query']->limit($limit + 1)->get()->all());
        } catch (QueryException $exception) {
            throw new ErpDataQueryException('Consulta inválida: '.Str::limit(strtok($exception->getPrevious()?->getMessage() ?? $exception->getMessage(), "\n") ?: '', 300));
        }

        $truncated = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $formatted = array_map(
            fn (object $row) => $this->formatRow((array) $row, $compiled['enum_columns'], $compiled['aggregate_columns']),
            $rows,
        );

        $result = [
            'columns' => $formatted === [] ? [] : array_keys($formatted[0]),
            'rows' => $formatted,
            'row_count' => count($formatted),
            'truncated' => $truncated,
            'applied' => $compiled['applied'],
        ];

        if ($formatted === [] && ($hints = $this->emptyResultHints($spec, $user)) !== []) {
            $result['hints'] = $hints;
            $result['hint_message'] = 'Nenhuma linha encontrada. Alguns filtros usam valores que não existem no banco. '
                .'Em hints estão os valores existentes de cada coluna filtrada (com o mesmo filtro de type), com a quantidade de registros. Refaça a consulta com o valor correto.';
        }

        return $result;
    }

    /**
     * Quando a consulta volta vazia: valores realmente existentes nas colunas de texto filtradas por = / in.
     *
     * Reaproveita o compilador (mesma allowlist, permissões e escopos), mantendo apenas os filtros de type.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, list<array{value: mixed, count: int}>>
     */
    private function emptyResultHints(array $spec, User $user): array
    {
        $filters = array_values(array_filter((array) ($spec['filters'] ?? []), 'is_array'));
        $isTypeFilter = fn (array $filter) => (string) Str::afterLast((string) ($filter['column'] ?? ''), '.') === 'type';
        $typeFilters = array_values(array_filter($filters, $isTypeFilter));
        $hints = [];

        foreach ($filters as $filter) {
            $column = (string) ($filter['column'] ?? '');
            $operator = strtolower((string) ($filter['op'] ?? '='));
            $values = $operator === 'in' ? (array) ($filter['values'] ?? []) : [$filter['value'] ?? null];

            if ($isTypeFilter($filter) || ! in_array($operator, ['=', 'in'], true) || isset($hints[$column]) || count($hints) >= 3) {
                continue;
            }

            if (str_ends_with($column, '_id') || $values === [] || array_filter($values, fn ($value) => ! is_string($value) || is_numeric($value) || Str::isUuid($value)) !== []) {
                continue;
            }

            try {
                $compiled = $this->compiler->compile([
                    'table' => $spec['table'] ?? null,
                    'joins' => $spec['joins'] ?? [],
                    'filters' => $typeFilters,
                    'group_by' => [['column' => $column, 'alias' => 'valor']],
                    'aggregates' => [['fn' => 'count', 'alias' => 'qtd']],
                    'limit' => 20,
                ], $user);

                $rows = $this->withTimeout(fn () => $compiled['query']->limit($compiled['limit'])->get()->all());
            } catch (ErpDataQueryException|QueryException) {
                continue;
            }

            if ($rows !== []) {
                $hints[$column] = array_map(fn (object $row) => ['value' => $row->valor, 'count' => (int) $row->qtd], $rows);
            }
        }

        return $hints;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, class-string>  $enumColumns
     * @param  list<string>  $aggregateColumns
     * @return array<string, mixed>
     */
    private function formatRow(array $row, array $enumColumns, array $aggregateColumns): array
    {
        $formatted = [];

        foreach ($row as $key => $value) {
            if (is_string($value) && is_numeric($value) && in_array($key, $aggregateColumns, true)) {
                $value = str_contains($value, '.') ? round((float) $value, 4) : (int) $value;
            }

            $formatted[$key] = $value;

            if (isset($enumColumns[$key]) && $value !== null) {
                /** @var class-string<BackedEnum> $enum */
                $enum = $enumColumns[$key];
                $case = $enum::tryFrom((string) $value);
                $formatted["{$key}_label"] = $case !== null && method_exists($case, 'label') ? $case->label() : null;
            }
        }

        return $formatted;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withTimeout(callable $callback): mixed
    {
        $timeout = (int) config('ai_data_query.limits.statement_timeout_ms', 5000);
        $connection = DB::connection();

        if ($timeout <= 0 || ! in_array($connection->getDriverName(), ['mysql'], true)) {
            return $callback();
        }

        $connection->statement('SET SESSION max_execution_time = '.$timeout);

        try {
            return $callback();
        } finally {
            $connection->statement('SET SESSION max_execution_time = 0');
        }
    }
}
