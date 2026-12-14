<?php

namespace App\Support\Status;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Junta a tabela status_definitions a uma consulta para devolver o nome da situação
 * exatamente como foi cadastrado pelo tenant (e não a chave técnica gravada no registro).
 *
 * O par (entity_type, key) é único, então o LEFT JOIN não multiplica linhas.
 */
final class StatusDefinitionJoin
{
    public const ALIAS = 'status_def';

    /**
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @param  string|null  $statusColumn  Coluna qualificada com a chave da situação (padrão: {tabela}.status).
     * @return TBuilder
     */
    public static function apply(
        EloquentBuilder|QueryBuilder $query,
        EntityType|string $entityType,
        ?string $statusColumn = null,
        string $alias = self::ALIAS,
    ): EloquentBuilder|QueryBuilder {
        $table = self::baseTable($query);
        $situationColumn = $statusColumn === null ? self::situationColumn($table) : null;
        $statusColumn ??= $table.'.status';
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return $query->leftJoin("status_definitions as {$alias}", function (JoinClause $join) use ($alias, $statusColumn, $type, $situationColumn) {
            if ($situationColumn === null) {
                $join->on("{$alias}.key", '=', $statusColumn)
                    ->where("{$alias}.entity_type", '=', $type);

                return;
            }

            $join->on("{$alias}.id", '=', $situationColumn)
                ->orOn(fn (JoinClause $legacy) => $legacy
                    ->whereNull($situationColumn)
                    ->on("{$alias}.key", '=', $statusColumn)
                    ->where("{$alias}.entity_type", '=', $type));
        });
    }

    /**
     * Variante para commercial_documents com tipos misturados: o catálogo de situação de cada linha
     * depende do tipo do documento (CommercialDocumentType::statusEntityType()).
     *
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function applyForCommercialDocuments(
        EloquentBuilder|QueryBuilder $query,
        string $table = 'commercial_documents',
        string $alias = self::ALIAS,
    ): EloquentBuilder|QueryBuilder {
        $cases = collect(CommercialDocumentType::cases())
            ->map(fn (CommercialDocumentType $type) => sprintf(
                "WHEN '%s' THEN '%s'",
                $type->value,
                $type->statusEntityType()->value,
            ))
            ->implode(' ');
        $fallback = EntityType::CommercialDocument->value;

        $situationColumn = self::situationColumn($table);

        return $query->leftJoin("status_definitions as {$alias}", function (JoinClause $join) use ($alias, $table, $cases, $fallback, $situationColumn) {
            if ($situationColumn === null) {
                $join->on("{$alias}.key", '=', "{$table}.status")
                    ->whereRaw("{$alias}.entity_type = CASE {$table}.type {$cases} ELSE '{$fallback}' END");

                return;
            }

            $join->on("{$alias}.id", '=', $situationColumn)
                ->orOn(fn (JoinClause $legacy) => $legacy
                    ->whereNull($situationColumn)
                    ->on("{$alias}.key", '=', "{$table}.status")
                    ->whereRaw("{$alias}.entity_type = CASE {$table}.type {$cases} ELSE '{$fallback}' END"));
        });
    }

    /**
     * Acrescenta status_label via subconsulta correlacionada em status_definitions. Use em consultas
     * com filtros dinâmicos (TQL, filtros de agente) onde um JOIN deixaria colunas ambíguas.
     *
     * @template TBuilder of EloquentBuilder|QueryBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function addLabelSelect(
        EloquentBuilder|QueryBuilder $query,
        EntityType|string $entityType,
        ?string $statusColumn = null,
        string $as = 'status_label',
    ): EloquentBuilder|QueryBuilder {
        $table = self::baseTable($query);
        $situationColumn = $statusColumn === null ? self::situationColumn($table) : null;
        $statusColumn ??= "{$table}.status";
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;

        if ($base->columns === null) {
            $query->select("{$table}.*");
        }

        $byKey = fn ($sub) => $sub->whereColumn('status_definitions.key', $statusColumn)
            ->where('status_definitions.entity_type', $type);

        return $query->addSelect([$as => DB::table('status_definitions')
            ->select('status_definitions.label')
            ->when(
                $situationColumn !== null,
                fn ($sub) => $sub->where(fn ($match) => $match
                    ->whereColumn('status_definitions.id', $situationColumn)
                    ->orWhere(fn ($legacy) => $byKey($legacy->whereNull($situationColumn)))),
                $byKey,
            )
            ->limit(1)]);
    }

    /**
     * Nome cadastrado da situação de um único registro (consulta direta em status_definitions).
     */
    public static function labelFor(EntityType|string $entityType, mixed $key): ?string
    {
        $key = $key instanceof \BackedEnum ? (string) $key->value : (is_scalar($key) ? (string) $key : null);

        if ($key === null || $key === '') {
            return null;
        }

        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return DB::table('status_definitions')
            ->where('entity_type', $type)
            ->where('key', $key)
            ->value('label') ?? $key;
    }

    /**
     * Nomes cadastrados para um conjunto fixo de chaves (gráficos com ordem definida pela tela).
     * Mantém as chaves e a ordem recebidas; usa a própria chave quando não há cadastro.
     *
     * @param  list<string>  $keys
     * @return array<string, string> chave => nome cadastrado
     */
    public static function labelsFor(EntityType|string $entityType, array $keys): array
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;
        $labels = DB::table('status_definitions')
            ->where('entity_type', $type)
            ->whereIn('key', $keys)
            ->pluck('label', 'key');

        $result = [];

        foreach ($keys as $key) {
            $result[$key] = (string) ($labels[$key] ?? $key);
        }

        return $result;
    }

    /**
     * Troca os nomes de um mapa chave => nome pelos cadastrados em Status para documentos
     * comerciais de um único tipo (o tipo é lido da própria consulta). Mantém chaves e ordem;
     * sem cadastro para a chave, fica o nome recebido.
     *
     * @param  array<string, string>  $labels
     * @return array<string, string>
     */
    public static function catalogLabelsForCommercialDocuments(EloquentBuilder|QueryBuilder $query, array $labels): array
    {
        $rawType = (clone $query)->value(self::baseTable($query).'.type');
        $type = $rawType instanceof CommercialDocumentType ? $rawType : CommercialDocumentType::tryFrom((string) $rawType);

        if ($type === null || $labels === []) {
            return $labels;
        }

        $catalog = DB::table('status_definitions')
            ->where('entity_type', $type->statusEntityType()->value)
            ->whereIn('key', array_keys($labels))
            ->pluck('label', 'key');

        foreach ($labels as $key => $label) {
            $labels[$key] = (string) ($catalog[$key] ?? $label);
        }

        return $labels;
    }

    /**
     * Contagem por situação já com o nome cadastrado (para gráficos/resumos).
     * Sem $entityType, trata commercial_documents com tipos misturados.
     *
     * @return Collection<string, int> nome da situação => quantidade
     */
    public static function countByLabel(EloquentBuilder|QueryBuilder $query, EntityType|string|null $entityType = null): Collection
    {
        $table = self::baseTable($query);
        $label = sprintf('COALESCE(%s.label, %s.status)', self::ALIAS, $table);

        $entityType === null
            ? self::applyForCommercialDocuments($query, $table)
            : self::apply($query, $entityType);

        return $query
            ->selectRaw("{$label} as status_label, COUNT(*) as total")
            ->groupByRaw($label)
            ->pluck('total', 'status_label')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Expressão de seleção do nome cadastrado, com a chave como último recurso quando não há cadastro.
     */
    public static function labelColumn(string $statusColumn, string $as = 'status_label', string $alias = self::ALIAS): Expression
    {
        return DB::raw("COALESCE({$alias}.label, {$statusColumn}) as {$as}");
    }

    /**
     * Expressão agregável (para consultas com GROUP BY na chave da situação).
     */
    public static function aggregatedLabelColumn(string $statusColumn, string $as = 'status_label', string $alias = self::ALIAS): Expression
    {
        return DB::raw("COALESCE(MAX({$alias}.label), {$statusColumn}) as {$as}");
    }

    /**
     * Coluna da situação (status_definition_id) quando a tabela já a tem: o nome exibido é o da
     * situação do registro, não o da base gravada em status.
     */
    private static function situationColumn(string $table): ?string
    {
        static $cache = [];
        $key = DB::connection()->getName().':'.$table;

        if (! array_key_exists($key, $cache)) {
            $cache[$key] = Schema::hasColumn($table, 'status_definition_id');
        }

        return $cache[$key] ? "{$table}.status_definition_id" : null;
    }

    private static function baseTable(EloquentBuilder|QueryBuilder $query): string
    {
        $from = $query instanceof EloquentBuilder ? $query->getModel()->getTable() : (string) $query->from;

        return trim(preg_split('/\s+as\s+/i', $from)[0]);
    }
}
