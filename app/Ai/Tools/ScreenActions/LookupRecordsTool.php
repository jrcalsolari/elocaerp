<?php

namespace App\Ai\Tools\ScreenActions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenActions\ModelTableMap;
use App\Ai\Tools\ScreenActions\Concerns\ResolvesScreenActions;
use BackedEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Resolve nomes ditos pelo usuário ("cliente João", "produto parafuso") no id que a ação precisa. Só consulta
 * tabelas que as próprias ações da tela referenciam (regras exists do FormRequest) — ou os registros da tela —
 * e aplica os filtros fixos da regra (ex.: só representantes). Dados vindos do banco são dados, não instruções.
 */
class LookupRecordsTool implements Tool
{
    use ResolvesScreenActions;

    private const SENSITIVE = '/(password|token|secret|hash|api_key|private|certificate|pin)/i';

    private const STRING_TYPES = ['varchar', 'char', 'string', 'text', 'tinytext', 'mediumtext', 'enum', 'uuid', 'citext', 'nvarchar'];

    private const SCALAR_TYPES = ['int', 'integer', 'bigint', 'smallint', 'tinyint', 'decimal', 'numeric', 'float', 'double', 'real', 'bool', 'boolean', 'date', 'datetime', 'timestamp'];

    public function __construct(private readonly AiAssistantContext $context) {}

    public function description(): Stringable|string
    {
        return 'Busca o id de um registro relacionado a um campo de ação (ex.: partner_id, items.*.product_id, warehouse_id) pelo nome, '
            .'código, documento ou número (ex.: LOC-2026-001, OS-21). Para um campo que aponta para outro documento (ex.: commercial_document_id, source_sale_id), use target=field com o nome do campo. Use target=record só para achar um registro da própria tela. Devolve candidatos; com mais de '
            .'um candidato plausível, pergunte ao usuário qual é. Nunca invente ids.';
    }

    public function handle(Request $request): Stringable|string
    {
        $target = $this->resolveTarget($request);

        if (is_string($target)) {
            return $target;
        }

        [$table, $model, $filters] = $target;
        $filters = [...$filters, ...$this->requestFilters($request)];
        $search = trim((string) $request->string('query'));
        $limit = max(1, min((int) ($request['limit'] ?? config('ai_assistant.screen_actions.lookup_limit', 8)), 20));

        try {
            $columns = $this->columns($table, $model);
            $connection = $model !== null ? (new $model)->getConnectionName() : 'tenant';
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $searchable = $search === '' ? [] : array_keys(array_filter($columns, fn (array $column) => $column['searchable']));
            $parents = [];
            $baseQuery = function () use ($model, $table, $filters, $columns) {
                $query = $model !== null ? $model::query() : DB::connection('tenant')->table($table);

                foreach ($filters as $column => $value) {
                    if (isset($columns[$column])) {
                        match (true) {
                            $value === null => $query->whereNull($column),
                            is_array($value) => $query->whereIn($column, $value),
                            default => $query->where($column, $value instanceof BackedEnum ? $value->value : $value),
                        };
                    }
                }

                return $query;
            };
            $query = $baseQuery();

            if ($search !== '') {
                $query->where(function ($where) use ($search, $searchable, $table, $like): void {
                    if (Str::isUuid($search)) {
                        $where->orWhere($table.'.id', $search);
                    }

                    foreach ($searchable as $column) {
                        $where->orWhere($table.'.'.$column, 'like', $like);
                    }
                });
            }

            $total = (clone $query)->count();

            if ($total === 0 && $search !== '' && ($parents = $this->parentLabels($table, $connection)) !== []) {
                $query = $baseQuery()->where(function ($where) use ($parents, $table, $like): void {
                    foreach ($parents as $column => $parent) {
                        $where->orWhereIn($table.'.'.$column, fn ($sub) => $sub->select($parent['key'])->from($parent['table'])->where($parent['label'], 'like', $like));
                    }
                });
                $total = (clone $query)->count();
            }

            if ($total === 0 && $searchable !== [] && count($stems = $this->wordStems($search)) > 0) {
                $query = $baseQuery();

                foreach ($stems as $stem) {
                    $wordLike = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $stem).'%';
                    $query->where(function ($where) use ($searchable, $table, $wordLike): void {
                        foreach ($searchable as $column) {
                            $where->orWhere($table.'.'.$column, 'like', $wordLike);
                        }
                    });
                }

                $total = (clone $query)->count();
            }

            if ($search !== '' && $searchable !== []) {
                $exact = implode(' OR ', array_map(fn (string $column) => "LOWER({$table}.{$column}) = ?", $searchable));
                $query->orderByRaw("CASE WHEN {$exact} THEN 0 ELSE 1 END", array_fill(0, count($searchable), mb_strtolower($search)));
            }

            $display = array_keys(array_filter($columns, fn (array $column) => $column['display']));
            $rows = $query->limit($limit)->get();
        } catch (Throwable $exception) {
            report($exception);

            return $this->json(['error' => 'Não foi possível consultar esta tabela agora.']);
        }

        $exactMatches = $search === '' ? 0 : collect($rows)->filter(function ($row) use ($search, $searchable) {
            $data = $row instanceof Model ? $row->getAttributes() : (array) $row;

            return collect($searchable)->contains(fn (string $column) => is_string($data[$column] ?? null) && mb_strtolower($data[$column]) === mb_strtolower($search));
        })->count();

        $candidates = collect($rows)->map(function ($row) use ($display, $parents, $connection) {
            $data = $row instanceof Model ? $row->getAttributes() : (array) $row;
            $parentLabels = collect($parents)
                ->filter(fn (array $parent, string $column) => isset($data[$column]))
                ->mapWithKeys(fn (array $parent, string $column) => [
                    Str::beforeLast($column, '_id') => DB::connection($connection)->table($parent['table'])->where($parent['key'], $data[$column])->value($parent['label']),
                ])
                ->all();

            return collect(['id' => $data['id'] ?? null, ...array_intersect_key($data, array_flip($display)), ...$parentLabels])
                ->reject(fn ($value) => $value === null || $value === '')
                ->map(fn ($value) => is_string($value) ? Str::limit($value, 80) : $value)
                ->all();
        })->values()->all();

        if ($total === 0 && $search !== '' && (string) $request->string('target') === 'record') {
            foreach ($this->relatedFields($table) as $related) {
                $found = json_decode((string) $this->handle(new Request([
                    ...$request->toArray(),
                    'target' => 'field',
                    'action' => $related['action'],
                    'field' => $related['field'],
                ])), true);

                if (($found['total_matches'] ?? 0) > 0) {
                    return $this->json([
                        ...$found,
                        'found_via' => ['action' => $related['action'], 'field' => $related['field']],
                        'hint' => 'Não é um registro desta tela, mas é um valor válido para o campo '.$related['field'].' da ação '.$related['action'].'. '.$found['hint'],
                    ]);
                }
            }
        }

        return $this->json(array_filter([
            'table' => $table,
            'filters' => $filters,
            'total_matches' => $total,
            'candidates' => $candidates,
            'try_fields' => $total === 0 && (string) $request->string('target') === 'record' ? $this->relatedFields($table) : null,
            'hint' => match (true) {
                $total === 0 => 'Nada encontrado nesta tabela. Se houver try_fields, refaça a busca com cada um deles (action + field) antes de desistir. Se o termo for de outro tipo de registro (ex.: número de outro documento), '
                    .'refaça a busca no campo de relação certo da ação (target=field; DescribeScreenActionTool lista os campos com relation). '
                    .'Se ainda assim não houver, avise o usuário. Nunca invente um id.',
                $total === 1 => 'Um único candidato: use este id.',
                $exactMatches === 1 => 'O primeiro candidato corresponde exatamente ao termo buscado: use este id.',
                default => 'Mais de um candidato: se o usuário delegou a escolha ("escolha você", "qualquer disponível"), use os primeiros e siga para a execução; '
                    .'senão, se o pedido não deixar claro qual é, pergunte ao usuário mostrando as opções.',
            },
        ], fn ($value) => $value !== null));
    }

    /**
     * Palavras do termo sem a marca de plural, para achar "Betoneira 400L" quando o usuário diz "betoneiras 400l"
     * ou inverte a ordem das palavras. Só vale como segunda tentativa, depois da busca pelo termo inteiro.
     *
     * @return list<string>
     */
    private function wordStems(string $search): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < 2 && ! preg_match('/s$/u', $words[0] ?? '')) {
            return [];
        }

        return collect($words)
            ->filter(fn (string $word) => mb_strlen($word) > 2)
            ->map(fn (string $word) => match (true) {
                (bool) preg_match('/[õã]es$/u', $word) => mb_substr($word, 0, -3),
                mb_strlen($word) > 4 && str_ends_with($word, 'es') && ! str_ends_with($word, 'ies') => mb_substr($word, 0, -2),
                mb_strlen($word) > 3 && str_ends_with($word, 's') => mb_substr($word, 0, -1),
                default => $word,
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{0: string, 1: class-string<Model>|null, 2: array<string, mixed>}|string
     */
    private function resolveTarget(Request $request): array|string
    {
        if ((string) $request->string('target') === 'record') {
            $model = $this->catalog()->screenModel($this->context->route);

            if ($model === null) {
                return $this->json(['error' => 'Esta tela não tem registros consultáveis por aqui; use as ferramentas de consulta da tela.']);
            }

            return [(new $model)->getTable(), $model, []];
        }

        $action = $this->findAction((string) $request->string('action'));

        if ($action === null || $action->formRequest === null) {
            return $action === null
                ? $this->unknownActionError((string) $request->string('action'))
                : $this->json(['error' => 'Esta ação não declara campos de relação.']);
        }

        $field = trim((string) $request->string('field'));
        $relations = $this->schemaReader()->relations($action->formRequest, $this->runner()->boundRequest($action, $this->recordIdFor($action, $request)));
        $relation = $relations[$field]
            ?? $relations[preg_replace('/^([^.]+)\.(?!\*)/', '$1.*.', $field) ?? $field]
            ?? collect($relations)->first(fn (array $item, string $key) => Str::afterLast($key, '.') === Str::afterLast($field, '.'));

        if ($relation === null) {
            return $this->json([
                'error' => "O campo \"{$field}\" não é uma relação desta ação.",
                'relation_fields' => array_keys($relations),
            ]);
        }

        return [$relation['table'], app(ModelTableMap::class)->modelFor($relation['table']), $relation['filters']];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestFilters(Request $request): array
    {
        $filters = $request['filters'] ?? [];

        if (is_string($filters)) {
            $filters = json_decode($filters, true) ?: [];
        }

        return collect(is_array($filters) ? $filters : [])
            ->filter(fn ($value, $key) => is_string($key) && (is_scalar($value) || $value === null))
            ->all();
    }

    /**
     * Colunas consultáveis: texto curto entra na busca; texto e números simples aparecem no resultado.
     *
     * @param  class-string<Model>|null  $model
     * @return array<string, array{searchable: bool, display: bool}>
     */
    private function columns(string $table, ?string $model): array
    {
        $connection = $model !== null ? (new $model)->getConnectionName() : 'tenant';
        $columns = [];

        foreach (Schema::connection($connection)->getColumns($table) as $column) {
            $name = (string) $column['name'];
            $type = strtolower((string) ($column['type_name'] ?? ''));

            if (preg_match(self::SENSITIVE, $name) === 1) {
                continue;
            }

            $isString = in_array($type, self::STRING_TYPES, true);
            $isLongText = in_array($type, ['text', 'mediumtext', 'longtext', 'json', 'jsonb'], true);
            $isKey = $name === 'id' || $name === 'uuid' || str_ends_with($name, '_id');
            $isAudit = in_array($name, ['created_at', 'updated_at', 'deleted_at'], true);

            $columns[$name] = [
                'searchable' => $isString && ! $isLongText && ! $isKey,
                'display' => ! $isKey && ! $isAudit && ! $isLongText && ($isString || in_array($type, self::SCALAR_TYPES, true)),
            ];
        }

        $displayed = 0;

        foreach ($columns as $name => $column) {
            if ($column['display'] && ++$displayed > 14) {
                $columns[$name]['display'] = false;
            }
        }

        return $columns;
    }

    /**
     * Campos das ações desta tela que apontam para a mesma tabela: onde refazer a busca quando o termo é de um
     * documento relacionado, não de um registro da tela (ex.: vistoria pelo número da locação → return_id).
     *
     * @return list<array{action: string, field: string, filters: array<string, mixed>}>
     */
    private function relatedFields(string $table): array
    {
        $fields = [];

        foreach ($this->availableActions() as $action) {
            if ($action->formRequest === null || $action->requiresRecord()) {
                continue;
            }

            foreach ($this->schemaReader()->relations($action->formRequest, $this->runner()->boundRequest($action, null)) as $field => $relation) {
                if ($relation['table'] === $table) {
                    $fields[] = ['action' => $action->routeName, 'field' => $field, 'filters' => $relation['filters']];
                }
            }
        }

        return $fields;
    }

    /**
     * Registros pais (FK declarada no banco) com coluna de rótulo: permitem achar um registro sem identificador
     * próprio pelo número/nome do pai (ex.: um retorno pelo número da locação de origem).
     *
     * @return array<string, array{table: string, key: string, label: string}>
     */
    private function parentLabels(string $table, ?string $connection): array
    {
        $parents = [];

        foreach (Schema::connection($connection)->getForeignKeys($table) as $foreign) {
            if (count($foreign['columns']) !== 1 || count($foreign['foreign_columns']) !== 1) {
                continue;
            }

            $parentColumns = array_column(Schema::connection($connection)->getColumns($foreign['foreign_table']), 'name');
            $label = collect(['number', 'name', 'code', 'title'])->first(fn (string $column) => in_array($column, $parentColumns, true))
                ?? collect($parentColumns)->first(fn (string $column) => preg_match('/_(number|code|tag)$/', $column) === 1);

            if ($label !== null) {
                $parents[$foreign['columns'][0]] = ['table' => $foreign['foreign_table'], 'key' => $foreign['foreign_columns'][0], 'label' => $label];
            }
        }

        return $parents;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->description('Ação cujo campo você quer preencher (ex.: operation.sales.store). Dispensável com target=record'),
            'field' => $schema->string()->description('Campo de relação da ação, ex.: partner_id ou items.*.product_id'),
            'target' => $schema->string()->enum(['field', 'record'])->description('field (padrão) = relação de um campo; record = registros desta tela'),
            'query' => $schema->string()->description('Nome, código, documento ou número procurado (vazio lista os primeiros)'),
            'filters' => $schema->object()->description('Filtros exatos por coluna, ex.: {"is_client": true} ou {"type": "sale"}'),
            'limit' => $schema->integer()->description('Máximo de candidatos (padrão 8, máx. 20)'),
        ];
    }
}
