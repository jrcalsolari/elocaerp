<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Resolve o valor de uma coluna de relacionamento (FK):
 *
 * 1. É um ID existente? Usa.
 * 2. Senão, procura pelo nome (e código/documento) na tabela relacionada; mais de um resultado é ambíguo.
 * 3. Não achou: conforme a política da coluna, cria o registro relacionado pela regra da tela dele,
 *    trata como erro ou deixa vazio.
 *
 * Valores iguais são resolvidos uma vez só por importação (e criados uma vez só).
 */
final class ForeignKeyResolver
{
    public const POLICY_CREATE = 'create';

    public const POLICY_ERROR = 'error';

    public const POLICY_NULL = 'null';

    /** @var array<string, string|null> chave da busca => id encontrado */
    private array $found = [];

    /** @var array<string, array{id: ?string, error: ?string}> */
    private array $createdByToken = [];

    /**
     * Valores não encontrados por campo, para a revisão.
     *
     * @var array<string, array<string, array{value: string, count: int, created: bool}>>
     */
    private array $unresolved = [];

    /** @var array<string, list<string>> */
    private array $columnsCache = [];

    public function __construct(
        private readonly ImportableEntityRegistry $registry,
        private readonly ?User $user,
    ) {}

    /**
     * @param  array<string, mixed>  $field
     * @return array{value: ?string, error: ?string}
     */
    public function resolve(array $field, string $raw, string $policy): array
    {
        $reference = $field['reference'];
        $table = (string) $reference['table'];
        $column = (string) $reference['column'];
        $value = trim($raw);
        $label = (string) ($reference['entity_label'] ?? Str::lower((string) $field['label']));

        if ($value === '') {
            return ['value' => null, 'error' => null];
        }

        $direct = $this->findBy($table, $column, $value);

        if ($direct !== null) {
            return ['value' => $direct, 'error' => null];
        }

        if ($column === 'id' && Str::isUuid($value)) {
            return ['value' => null, 'error' => "ID \"{$value}\" não existe em {$label}"];
        }

        $matches = $this->searchByName($table, $column, (string) $reference['display'], $value);

        if (count($matches) > 1) {
            return ['value' => null, 'error' => "\"{$value}\" corresponde a mais de um registro em {$label}; use o código ou o ID"];
        }

        if (count($matches) === 1) {
            return ['value' => $matches[0], 'error' => null];
        }

        $token = ImportValueNormalizer::token($value);
        $this->unresolved[$field['key']][$token] ??= ['value' => $value, 'count' => 0, 'created' => false];
        $this->unresolved[$field['key']][$token]['count']++;

        return match ($policy) {
            self::POLICY_CREATE => $this->create($field, $value, $token),
            self::POLICY_NULL => $field['required']
                ? ['value' => null, 'error' => "\"{$value}\" não encontrado em {$label} e o campo é obrigatório"]
                : ['value' => null, 'error' => null],
            default => ['value' => null, 'error' => "\"{$value}\" não encontrado em {$label}"],
        };
    }

    /**
     * @return array<string, array<string, array{value: string, count: int, created: bool}>>
     */
    public function unresolved(): array
    {
        return $this->unresolved;
    }

    /**
     * Quem recebe a criação automática do relacionamento, ou o motivo de não poder criar.
     *
     * @param  array<string, mixed>  $field
     * @return array{entity: ?ImportableEntity, reason: ?string}
     */
    public function creationTarget(array $field): array
    {
        $entity = $this->registry->forReference((string) $field['reference']['table'], (string) $field['key']);

        if ($entity === null) {
            return ['entity' => null, 'reason' => 'este cadastro não pode ser criado automaticamente'];
        }

        $permission = $entity->createPermission();

        if ($permission !== null && $this->user !== null && ! PermissionChecker::userCan($this->user, $permission)) {
            return ['entity' => null, 'reason' => "sem permissão para cadastrar {$entity->singular()}"];
        }

        return ['entity' => $entity, 'reason' => null];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{value: ?string, error: ?string}
     */
    private function create(array $field, string $value, string $token): array
    {
        $cacheKey = $field['reference']['table'].'|'.$token;

        if (isset($this->createdByToken[$cacheKey])) {
            $cached = $this->createdByToken[$cacheKey];

            return ['value' => $cached['id'], 'error' => $cached['error']];
        }

        ['entity' => $entity, 'reason' => $reason] = $this->creationTarget($field);

        if ($entity === null) {
            return $this->rememberCreation($cacheKey, null, "\"{$value}\" não encontrado: {$reason}");
        }

        $payload = $entity->preparePayload([
            ...$entity->defaults(),
            $entity->displayColumn() => $value,
            ...$entity->forcedValues(),
        ], null);

        $validation = $entity->validate($payload, null);

        if (! $validation['valid']) {
            $first = collect($validation['errors'])->flatten()->first() ?? 'dados insuficientes';

            return $this->rememberCreation($cacheKey, null, "não foi possível criar {$entity->singular()} \"{$value}\": {$first}");
        }

        try {
            $record = DB::transaction(fn () => $entity->create([
                ...$validation['data'],
                ...array_diff_key($entity->forcedValues(), $validation['data']),
            ]));
        } catch (Throwable $exception) {
            return $this->rememberCreation($cacheKey, null, "não foi possível criar {$entity->singular()} \"{$value}\": ".Str::limit($exception->getMessage(), 160));
        }

        $this->unresolved[$field['key']][$token]['created'] = true;

        return $this->rememberCreation($cacheKey, (string) $record->getKey(), null);
    }

    /**
     * @return array{value: ?string, error: ?string}
     */
    private function rememberCreation(string $cacheKey, ?string $id, ?string $error): array
    {
        $this->createdByToken[$cacheKey] = ['id' => $id, 'error' => $error];

        return ['value' => $id, 'error' => $error];
    }

    private function findBy(string $table, string $column, string $value): ?string
    {
        $key = "{$table}|{$column}|=|{$value}";

        if (array_key_exists($key, $this->found)) {
            return $this->found[$key];
        }

        if ($column === 'id' && ! Str::isUuid($value) && ! ctype_digit($value)) {
            return $this->found[$key] = null;
        }

        $match = $this->base($table)->where($column, $value)->value($column);

        return $this->found[$key] = $match !== null ? (string) $match : null;
    }

    /**
     * @return list<string>
     */
    private function searchByName(string $table, string $column, string $display, string $value): array
    {
        $key = "{$table}|{$display}|~|".ImportValueNormalizer::token($value);

        if (array_key_exists($key, $this->found)) {
            return $this->found[$key] === null ? [] : explode(',', $this->found[$key]);
        }

        $columns = $this->columns($table);
        $searchable = array_values(array_unique(array_filter(
            [$display, 'code', 'sku', 'trade_name'],
            fn (string $candidate) => in_array($candidate, $columns, true),
        )));
        $digits = BrazilianInputNormalizer::digitsOnly($value) ?? '';

        $matches = [];

        foreach ($searchable as $searchColumn) {
            $matches = $this->base($table)
                ->whereRaw('LOWER('.$this->wrap($searchColumn).') = ?', [mb_strtolower($value)])
                ->limit(2)
                ->pluck($column)
                ->map(fn ($id) => (string) $id)
                ->all();

            if ($matches !== []) {
                break;
            }
        }

        if ($matches === [] && in_array(strlen($digits), [11, 14], true) && in_array('document_digits', $columns, true)) {
            $matches = $this->base($table)->where('document_digits', $digits)->limit(2)->pluck($column)->map(fn ($id) => (string) $id)->all();
        }

        $this->found[$key] = $matches === [] ? null : implode(',', $matches);

        return $matches;
    }

    private function base(string $table): Builder
    {
        $query = DB::table($table);

        if (in_array('deleted_at', $this->columns($table), true)) {
            $query->whereNull('deleted_at');
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function columns(string $table): array
    {
        return $this->columnsCache[$table] ??= Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
    }

    private function wrap(string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($column);
    }
}
