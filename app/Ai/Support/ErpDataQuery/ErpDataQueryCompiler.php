<?php

namespace App\Ai\Support\ErpDataQuery;

use App\Models\User;
use App\Support\Organization\LocationAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Compila a consulta declarativa da IA em um Query Builder seguro.
 *
 * Nada do que a IA envia é interpolado: tabelas e colunas são validadas contra a allowlist e o schema real,
 * valores entram sempre como bindings, joins só seguem FKs existentes.
 */
final class ErpDataQueryCompiler
{
    private const IDENTIFIER = '/^[a-z][a-z0-9_]{0,63}$/';

    private const FILTER_OPERATORS = ['=', '!=', '>', '>=', '<', '<=', 'in', 'not_in', 'like', 'between', 'is_null', 'not_null'];

    private const HAVING_OPERATORS = ['=', '!=', '>', '>=', '<', '<='];

    private const AGGREGATES = ['count', 'count_distinct', 'sum', 'avg', 'min', 'max'];

    private const BUCKETS = ['day', 'week', 'month', 'year'];

    public function __construct(
        private readonly ErpDataQueryCatalog $catalog,
    ) {}

    /**
     * @param  array<string, mixed>  $spec
     * @return array{query: Builder, limit: int, enum_columns: array<string, class-string>, aggregate_columns: list<string>, applied: array<string, mixed>}
     */
    public function compile(array $spec, User $user): array
    {
        $limits = (array) config('ai_data_query.limits', []);
        $root = $this->identifier((string) ($spec['table'] ?? ''), 'tabela');
        $this->assertTableAllowed($root);

        $query = DB::table($root);
        /** @var array<string, string> $tables alias => tabela real */
        $tables = [$root => $root];

        $joins = $this->objects($spec['joins'] ?? [], 'table', 'joins');
        $this->assertMax($joins, (int) ($limits['max_joins'] ?? 4), 'joins');

        foreach ($joins as $join) {
            [$joinAlias, $joinTable] = $this->applyJoin($query, $join, $tables);
            $tables[$joinAlias] = $joinTable;
        }

        $this->applyScopes($query, $root, $root);

        $filters = $this->objects($spec['filters'] ?? [], 'column', 'filters');
        $this->assertMax($filters, (int) ($limits['max_filters'] ?? 12), 'filtros');
        $typeValues = [];

        foreach ($filters as $filter) {
            $this->applyFilter($query, $filter, $root, $tables, $typeValues);
        }

        $this->authorizeTables($user, $tables, $typeValues);

        $grammar = $query->getGrammar();
        $aliases = [];
        $aggregateExpressions = [];
        $enumColumns = [];

        $groupedColumns = [];
        $groupBy = $this->objects($spec['group_by'] ?? [], 'column', 'group_by');
        $this->assertMax($groupBy, (int) ($limits['max_group_by'] ?? 4), 'group_by');

        foreach ($groupBy as $group) {
            [$source, $table, $column] = $this->columnRef((string) ($group['column'] ?? ''), $root, $tables);
            $bucket = isset($group['bucket']) && $group['bucket'] !== '' ? (string) $group['bucket'] : null;
            $expression = $bucket === null
                ? $grammar->wrap("{$source}.{$column}")
                : $this->bucketExpression($grammar->wrap("{$source}.{$column}"), $bucket);
            $alias = $this->alias($group['alias'] ?? null, $this->defaultAlias($source, $column, $root).($bucket ? "_{$bucket}" : ''), $aliases);

            $query->selectRaw("{$expression} as {$grammar->wrap($alias)}");
            $query->groupByRaw($expression);
            $groupedColumns["{$source}.{$column}"] ??= $alias;

            if ($bucket === null && ($enum = $this->enumFor($table, $column)) !== null) {
                $enumColumns[$alias] = $enum;
            }
        }

        $aggregates = $this->objects($spec['aggregates'] ?? [], 'fn', 'aggregates');
        $this->assertMax($aggregates, (int) ($limits['max_aggregates'] ?? 6), 'agregações');

        foreach ($aggregates as $aggregate) {
            $function = strtolower((string) ($aggregate['fn'] ?? 'count'));

            if (! in_array($function, self::AGGREGATES, true)) {
                throw new ErpDataQueryException("Agregação inválida: {$function}. Use: ".implode(', ', self::AGGREGATES).'.');
            }

            $columnRef = (string) ($aggregate['column'] ?? '');

            if ($columnRef === '' || $columnRef === '*') {
                if ($function !== 'count') {
                    throw new ErpDataQueryException("A agregação {$function} exige uma coluna.");
                }

                $expression = 'count(*)';
                $defaultAlias = 'total';
            } else {
                [$source, , $column] = $this->columnRef($columnRef, $root, $tables);
                $wrapped = $grammar->wrap("{$source}.{$column}");

                if (! empty($aggregate['minus'])) {
                    if (! in_array($function, ['sum', 'avg', 'min', 'max'], true)) {
                        throw new ErpDataQueryException('minus só pode ser usado com sum, avg, min ou max.');
                    }

                    [$minusSource, , $minusColumn] = $this->columnRef((string) $aggregate['minus'], $root, $tables);
                    $wrapped = "({$wrapped} - coalesce({$grammar->wrap("{$minusSource}.{$minusColumn}")}, 0))";
                }

                $expression = $function === 'count_distinct' ? "count(distinct {$wrapped})" : "{$function}({$wrapped})";
                $defaultAlias = "{$function}_{$column}";
            }

            $alias = $this->alias($aggregate['alias'] ?? null, $defaultAlias, $aliases);
            $aggregateExpressions[$alias] = $expression;
            $query->selectRaw("{$expression} as {$grammar->wrap($alias)}");
        }

        $select = $this->list($spec['select'] ?? []);

        if ($groupBy !== [] && $select !== []) {
            throw new ErpDataQueryException('Com group_by, use apenas group_by e aggregates (sem select).');
        }

        foreach ($select as $item) {
            $ref = is_array($item) ? (string) ($item['column'] ?? '') : (string) $item;
            [$source, $table, $column] = $this->columnRef($ref, $root, $tables);
            $alias = $this->alias(is_array($item) ? ($item['alias'] ?? null) : null, $this->defaultAlias($source, $column, $root), $aliases);
            $query->selectRaw("{$grammar->wrap("{$source}.{$column}")} as {$grammar->wrap($alias)}");

            if (($enum = $this->enumFor($table, $column)) !== null) {
                $enumColumns[$alias] = $enum;
            }
        }

        if ($select === [] && $groupBy === [] && $aggregates === []) {
            throw new ErpDataQueryException('Informe select (listagem), ou group_by e/ou aggregates (contagens e totais).');
        }

        foreach ($this->objects($spec['having'] ?? [], 'alias', 'having') as $having) {
            $alias = (string) ($having['alias'] ?? '');
            $operator = (string) ($having['op'] ?? '');

            if (! isset($aggregateExpressions[$alias])) {
                throw new ErpDataQueryException("having só aceita aliases de agregação: {$alias}.");
            }

            if (! in_array($operator, self::HAVING_OPERATORS, true)) {
                throw new ErpDataQueryException("Operador de having inválido: {$operator}.");
            }

            $value = $this->scalar($having['value'] ?? null);

            if (! is_numeric($value)) {
                throw new ErpDataQueryException("having em {$alias} exige um valor numérico.");
            }

            $query->havingRaw("{$aggregateExpressions[$alias]} {$operator} ?", [$value + 0]);
        }

        $orderBy = $this->objects($spec['order_by'] ?? [], 'by', 'order_by');

        foreach ($orderBy as $order) {
            $by = (string) ($order['by'] ?? '');
            $direction = strtolower((string) ($order['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

            if (in_array($by, $aliases, true)) {
                $query->orderBy($by, $direction);

                continue;
            }

            if (! str_contains($by, '.') && ! $this->catalog->hasColumn($root, $by)) {
                throw new ErpDataQueryException("order_by: alias desconhecido {$by}. Aliases disponíveis: ".implode(', ', $aliases).'.');
            }

            [$source, , $column] = $this->columnRef($by, $root, $tables);

            if ($groupBy !== []) {
                if (! isset($groupedColumns["{$source}.{$column}"])) {
                    throw new ErpDataQueryException('Com group_by, ordene por um alias ('.implode(', ', $aliases).') ou por uma coluna agrupada.');
                }

                $query->orderBy($groupedColumns["{$source}.{$column}"], $direction);

                continue;
            }

            $query->orderBy("{$source}.{$column}", $direction);
        }

        if ($orderBy === [] && $aggregateExpressions !== []) {
            $query->orderBy((string) array_key_first($aggregateExpressions), 'desc');
        }

        $maxRows = (int) ($limits['max_rows'] ?? 200);
        $requested = (int) ($spec['limit'] ?? 0);
        $limit = $requested > 0 ? min($requested, $maxRows) : (int) ($limits['default_rows'] ?? 50);

        return [
            'query' => $query,
            'limit' => $limit,
            'enum_columns' => $enumColumns,
            'aggregate_columns' => array_keys($aggregateExpressions),
            'applied' => [
                'tables' => $tables,
                'filters' => $filters,
                'limit' => $limit,
                'limit_capped' => $requested > $maxRows,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $join
     * @param  array<string, string>  $tables
     * @return array{0: string, 1: string} [alias, tabela]
     */
    private function applyJoin(Builder $query, array $join, array $tables): array
    {
        $table = $this->identifier((string) ($join['table'] ?? ''), 'tabela do join');
        $this->assertTableAllowed($table);
        $alias = isset($join['alias']) && $join['alias'] !== '' ? $this->identifier((string) $join['alias'], 'alias do join') : $table;

        if (isset($tables[$alias]) || ($alias !== $table && $this->catalog->isAllowed($alias))) {
            throw new ErpDataQueryException("O nome {$alias} já está em uso na consulta. Para juntar {$table} de novo, informe um alias diferente (ex.: {$table}_2).");
        }

        $candidates = [...$tables, $alias => $table];
        $leftRef = $this->preferJoinAlias((string) ($join['left_column'] ?? ''), $table, $alias, $tables);
        $rightRef = $this->preferJoinAlias((string) ($join['right_column'] ?? ''), $table, $alias, $tables);
        [$leftSource, $leftTable, $leftColumn] = $this->resolveRef($leftRef, $candidates);
        [$rightSource, $rightTable, $rightColumn] = $this->resolveRef($rightRef, $candidates);

        if ($rightSource === $alias && $leftSource !== $alias) {
            // ok: left já está na consulta, right é a nova tabela
        } elseif ($leftSource === $alias && $rightSource !== $alias) {
            [$leftSource, $leftTable, $leftColumn, $rightSource, $rightTable, $rightColumn] = [$rightSource, $rightTable, $rightColumn, $leftSource, $leftTable, $leftColumn];
        } else {
            throw new ErpDataQueryException("O join com {$alias} precisa ligar uma coluna de {$alias} a uma tabela já presente na consulta (".implode(', ', array_keys($tables)).').');
        }

        if (! $this->catalog->isRelated($leftTable, $leftColumn, $rightTable, $rightColumn)) {
            throw new ErpDataQueryException("Não existe relação (FK) entre {$leftTable}.{$leftColumn} e {$rightTable}.{$rightColumn}. Consulte GetErpSchemaTool para ver as relações.");
        }

        $kind = strtolower((string) ($join['kind'] ?? 'inner')) === 'left' ? 'left' : 'inner';
        $from = $alias === $table ? $table : "{$table} as {$alias}";

        $query->join($from, function (JoinClause $clause) use ($alias, $table, $leftSource, $leftColumn, $rightColumn) {
            $clause->on("{$leftSource}.{$leftColumn}", '=', "{$alias}.{$rightColumn}");
            $this->applyScopes($clause, $alias, $table);
        }, type: $kind);

        return [$alias, $table];
    }

    /**
     * No join com alias, "tabela.coluna" pelo nome real refere-se à tabela que está sendo juntada.
     *
     * @param  array<string, string>  $tables
     */
    private function preferJoinAlias(string $ref, string $table, string $alias, array $tables): string
    {
        $parts = explode('.', trim($ref));

        if ($alias !== $table && count($parts) === 2 && strtolower($parts[0]) === $table && ! isset($tables[$table])) {
            return "{$alias}.{$parts[1]}";
        }

        return $ref;
    }

    /**
     * Soft delete e restrição de filial/depósito, equivalentes aos global scopes dos models.
     */
    private function applyScopes(Builder $query, string $source, string $table): void
    {
        if ($this->catalog->hasRawColumn($table, 'deleted_at')) {
            $query->whereNull("{$source}.deleted_at");
        }

        if (! LocationAccess::shouldApplyScopes()) {
            return;
        }

        $config = $this->catalog->tableConfig($table);
        $access = app()->bound(LocationAccess::class)
            ? app(LocationAccess::class)
            : LocationAccess::resolveForAuthenticatedUser();

        if ($access->hasFullAccess()) {
            return;
        }

        foreach (['branch_column' => $access->branchIds(), 'warehouse_column' => $access->warehouseIds()] as $key => $ids) {
            if (! isset($config[$key])) {
                continue;
            }

            $ids ??= [];

            if ($ids === []) {
                $query->whereRaw('1 = 0');

                continue;
            }

            $query->whereIn("{$source}.{$config[$key]}", $ids);
        }
    }

    /**
     * @param  array<string, mixed>  $filter
     * @param  array<string, string>  $tables
     * @param  array<string, list<string>>  $typeValues
     */
    private function applyFilter(Builder $query, array $filter, string $root, array $tables, array &$typeValues): void
    {
        [$source, $table, $column] = $this->columnRef((string) ($filter['column'] ?? ''), $root, $tables);
        $operator = strtolower((string) ($filter['op'] ?? '='));
        $qualified = "{$source}.{$column}";

        if (! in_array($operator, self::FILTER_OPERATORS, true)) {
            throw new ErpDataQueryException("Operador inválido: {$operator}. Use: ".implode(', ', self::FILTER_OPERATORS).'.');
        }

        $values = array_values(array_map(fn ($value) => $this->scalar($value), (array) ($filter['values'] ?? [])));
        $value = $this->scalar($filter['value'] ?? null);

        $discriminator = $this->catalog->discriminator($table);

        if ($discriminator !== null && $discriminator['column'] === $column && in_array($operator, ['=', 'in'], true)) {
            $typeValues[$source] = array_values(array_unique([
                ...($typeValues[$source] ?? []),
                ...array_map('strval', $operator === 'in' ? $values : [$value]),
            ]));
        }

        match ($operator) {
            'in' => $values === [] ? throw new ErpDataQueryException("O filtro in em {$qualified} exige values.") : $query->whereIn($qualified, $values),
            'not_in' => $values === [] ? throw new ErpDataQueryException("O filtro not_in em {$qualified} exige values.") : $query->whereNotIn($qualified, $values),
            'between' => count($values) !== 2 ? throw new ErpDataQueryException("O filtro between em {$qualified} exige values com 2 itens.") : $query->whereBetween($qualified, $values),
            'is_null' => $query->whereNull($qualified),
            'not_null' => $query->whereNotNull($qualified),
            'like' => $query->where($qualified, 'like', str_contains((string) $value, '%') ? (string) $value : '%'.$value.'%'),
            '!=' => $query->where($qualified, '<>', $value),
            default => $value === null
                ? throw new ErpDataQueryException("O filtro {$operator} em {$qualified} exige value.")
                : $query->where($qualified, $operator, $value),
        };
    }

    /**
     * @param  array<string, string>  $tables
     * @param  array<string, list<string>>  $typeValues
     */
    private function authorizeTables(User $user, array $tables, array $typeValues): void
    {
        foreach ($tables as $source => $table) {
            $config = $this->catalog->tableConfig($table);

            if (isset($config['requires'])) {
                $parent = (string) $config['requires'];

                if (! in_array($parent, $tables, true)) {
                    throw new ErpDataQueryException("A tabela {$table} só pode ser consultada junto com {$parent} (faça o join e filtre {$parent}.type).");
                }

                continue;
            }

            if (! empty($config['discriminated'])) {
                $discriminator = $this->catalog->discriminator($table) ?? ['column' => 'type', 'permissions' => []];
                $values = $typeValues[$source] ?? [];

                if ($values === []) {
                    $known = implode(', ', array_keys($discriminator['permissions']));

                    throw new ErpDataQueryException("Filtro obrigatório em {$source}.{$discriminator['column']} (= ou in). Valores: {$known}.");
                }

                foreach ($values as $value) {
                    if (! array_key_exists($value, $discriminator['permissions'])) {
                        throw new ErpDataQueryException("Valor inválido para {$table}.{$discriminator['column']}: {$value}.");
                    }

                    $permission = $discriminator['permissions'][$value];

                    if (! $this->catalog->userHasAny($user, $permission)) {
                        throw ErpDataQueryException::permission("{$table} do tipo {$value}", $permission);
                    }
                }

                continue;
            }

            $permission = $config['permission'] ?? null;

            if (! $this->catalog->userHasAny($user, $permission)) {
                throw ErpDataQueryException::permission($table, $permission);
            }
        }
    }

    private function assertTableAllowed(string $table): void
    {
        if (! $this->catalog->isAllowed($table)) {
            throw new ErpDataQueryException("A tabela {$table} não está disponível para consulta. Consulte GetErpSchemaTool.");
        }
    }

    /**
     * Coluna "alias.coluna" (ou só "coluna" = tabela principal) de uma tabela já presente na consulta.
     *
     * @param  array<string, string>  $tables
     * @return array{0: string, 1: string, 2: string} [alias, tabela, coluna]
     */
    private function columnRef(string $ref, string $root, array $tables): array
    {
        $ref = trim($ref);

        if (! str_contains($ref, '.')) {
            $ref = "{$root}.{$ref}";
        }

        return $this->resolveRef($ref, $tables);
    }

    /**
     * @param  array<string, string>  $tables
     * @return array{0: string, 1: string, 2: string} [alias, tabela, coluna]
     */
    private function resolveRef(string $ref, array $tables): array
    {
        $parts = explode('.', trim($ref));

        if (count($parts) !== 2) {
            throw new ErpDataQueryException("Coluna inválida: {$ref}. Use o formato tabela.coluna.");
        }

        $source = $this->identifier($parts[0], 'tabela');

        if (! isset($tables[$source])) {
            $matches = array_keys($tables, $source, true);

            if (count($matches) === 1) {
                $source = $matches[0];
            } elseif ($matches !== []) {
                throw new ErpDataQueryException("A tabela {$source} aparece com os aliases ".implode(', ', $matches).'; use o alias na coluna (ex.: '.$matches[0].".{$parts[1]}).");
            } else {
                throw new ErpDataQueryException("A coluna {$ref} é de uma tabela fora da consulta (na consulta: {$this->describeTables($tables)}). Adicione um join com {$source}.");
            }
        }

        [$table, $column] = $this->rawColumnRef("{$tables[$source]}.{$parts[1]}");

        return [$source, $table, $column];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rawColumnRef(string $ref): array
    {
        $parts = explode('.', trim($ref));

        if (count($parts) !== 2) {
            throw new ErpDataQueryException("Coluna inválida: {$ref}. Use o formato tabela.coluna.");
        }

        $table = $this->identifier($parts[0], 'tabela');
        $column = $this->identifier($parts[1], 'coluna');
        $this->assertTableAllowed($table);

        if (! $this->catalog->hasColumn($table, $column)) {
            throw new ErpDataQueryException("A coluna {$table}.{$column} não existe ou não pode ser consultada.");
        }

        return [$table, $column];
    }

    /**
     * @param  array<string, string>  $tables
     */
    private function describeTables(array $tables): string
    {
        return implode(', ', array_map(
            fn (string $alias, string $table) => $alias === $table ? $table : "{$alias} ({$table})",
            array_keys($tables),
            $tables,
        ));
    }

    private function identifier(string $value, string $what): string
    {
        $value = strtolower(trim($value));

        if (preg_match(self::IDENTIFIER, $value) !== 1) {
            throw new ErpDataQueryException("Nome de {$what} inválido: {$value}.");
        }

        return $value;
    }

    /**
     * @param  list<string>  $aliases
     */
    private function alias(mixed $requested, string $fallback, array &$aliases): string
    {
        $alias = is_string($requested) && preg_match(self::IDENTIFIER, strtolower($requested)) === 1
            ? strtolower($requested)
            : $fallback;

        if (in_array($alias, $aliases, true)) {
            throw new ErpDataQueryException("Alias repetido: {$alias}.");
        }

        $aliases[] = $alias;

        return $alias;
    }

    private function defaultAlias(string $table, string $column, string $root): string
    {
        return $table === $root ? $column : "{$table}_{$column}";
    }

    private function bucketExpression(string $wrappedColumn, string $bucket): string
    {
        if (! in_array($bucket, self::BUCKETS, true)) {
            throw new ErpDataQueryException("bucket inválido: {$bucket}. Use: ".implode(', ', self::BUCKETS).'.');
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $format = ['day' => '%Y-%m-%d', 'week' => '%Y-W%W', 'month' => '%Y-%m', 'year' => '%Y'][$bucket];

            return "strftime('{$format}', {$wrappedColumn})";
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $format = ['day' => '%Y-%m-%d', 'week' => '%x-W%v', 'month' => '%Y-%m', 'year' => '%Y'][$bucket];

            return "date_format({$wrappedColumn}, '{$format}')";
        }

        throw new ErpDataQueryException("Agrupamento por data não suportado no banco {$driver}.");
    }

    /**
     * @return class-string|null
     */
    private function enumFor(string $table, string $column): ?string
    {
        $discriminator = $this->catalog->discriminator($table);

        if ($discriminator === null || $discriminator['column'] !== $column || empty($discriminator['enum'])) {
            return null;
        }

        return $discriminator['enum'];
    }

    private function scalar(mixed $value): string|int|float|null
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => (int) $value,
            is_int($value), is_float($value) => $value,
            is_string($value) && in_array(strtolower($value), ['true', 'false'], true) => strtolower($value) === 'true' ? 1 : 0,
            is_string($value) => $value,
            default => throw new ErpDataQueryException('Valores de filtro precisam ser texto ou número.'),
        };
    }

    /**
     * @param  list<mixed>  $items
     */
    private function assertMax(array $items, int $max, string $what): void
    {
        if (count($items) > $max) {
            throw new ErpDataQueryException("No máximo {$max} {$what} por consulta.");
        }
    }

    /**
     * Lista de objetos; itens em texto viram `[$key => texto]` (ex.: group_by: ["partners.name"]).
     *
     * @return list<array<string, mixed>>
     */
    private function objects(mixed $value, string $key, string $what): array
    {
        return array_map(function (mixed $item) use ($key, $what) {
            if (is_string($item)) {
                return [$key => $item];
            }

            if (! is_array($item)) {
                throw new ErpDataQueryException("Itens de {$what} precisam ser objetos.");
            }

            return $item;
        }, $this->list($value));
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        return is_array($value) ? array_values($value) : [];
    }
}
