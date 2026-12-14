<?php

namespace App\Support\Status;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de situações e transições do tenant atual, com memoização por request (binding scoped)
 * e cache por tenant invalidado a cada alteração (StatusDefinition/StatusTransition salvos ou excluídos).
 *
 * Ponto único de leitura do catálogo: evita uma consulta por chamada em loops (lançamento, importação).
 */
class StatusCatalogRepository
{
    private const CACHE_TTL_SECONDS = 3600;

    /** @var Collection<int, StatusDefinition>|null */
    private ?Collection $definitions = null;

    /** @var Collection<int, StatusTransition>|null */
    private ?Collection $transitions = null;

    private ?bool $workflowColumnsReady = null;

    /**
     * Todas as situações do tenant (ativas e inativas), ordenadas por módulo e ordem.
     *
     * @return Collection<int, StatusDefinition>
     */
    public function definitions(): Collection
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $rows = $this->remember('definitions', fn () => DB::table('status_definitions')
            ->orderBy('entity_type')
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all());

        return $this->definitions = StatusDefinition::hydrate($rows);
    }

    /**
     * @return Collection<int, StatusTransition>
     */
    public function transitions(): Collection
    {
        if ($this->transitions !== null) {
            return $this->transitions;
        }

        if (! $this->workflowColumnsReady()) {
            return $this->transitions = collect();
        }

        $rows = $this->remember('transitions', fn () => DB::table('status_transitions')
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all());

        return $this->transitions = StatusTransition::hydrate($rows);
    }

    /**
     * @return Collection<int, StatusDefinition>
     */
    public function forEntity(EntityType|string $entityType, bool $activeOnly = true): Collection
    {
        $type = $this->key($entityType);

        return $this->definitions()
            ->filter(fn (StatusDefinition $definition) => $definition->entityTypeValue() === $type
                && (! $activeOnly || $definition->is_active))
            ->values();
    }

    public function find(EntityType|string $entityType, ?string $key, bool $activeOnly = true): ?StatusDefinition
    {
        if ($key === null || $key === '') {
            return null;
        }

        return $this->forEntity($entityType, $activeOnly)
            ->first(fn (StatusDefinition $definition) => $definition->key === $key);
    }

    public function findById(?string $id): ?StatusDefinition
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->definitions()->first(fn (StatusDefinition $definition) => $definition->getKey() === $id);
    }

    /**
     * Situação aplicada quando o sistema leva o registro ao estado base informado:
     * a marcada como padrão da base; senão a de sistema (chave = base); senão a primeira da base.
     */
    public function baseDefault(EntityType|string $entityType, string $baseKey): ?StatusDefinition
    {
        $candidates = $this->forEntity($entityType)
            ->filter(fn (StatusDefinition $definition) => $definition->baseKey() === $baseKey);

        return $candidates->first(fn (StatusDefinition $definition) => $definition->is_base_default)
            ?? $candidates->first(fn (StatusDefinition $definition) => $definition->key === $baseKey)
            ?? $candidates->first();
    }

    public function initial(EntityType|string $entityType): ?StatusDefinition
    {
        $definitions = $this->forEntity($entityType);

        return $definitions->first(fn (StatusDefinition $definition) => $definition->is_initial)
            ?? $definitions->first(fn (StatusDefinition $definition) => $definition->is_default)
            ?? $definitions->first();
    }

    /**
     * @return Collection<int, StatusTransition>
     */
    public function transitionsFor(EntityType|string $entityType, bool $activeOnly = true): Collection
    {
        $type = $this->key($entityType);

        return $this->transitions()
            ->filter(fn (StatusTransition $transition) => ($transition->entity_type instanceof EntityType
                ? $transition->entity_type->value
                : (string) $transition->entity_type) === $type
                && (! $activeOnly || $transition->is_active))
            ->values();
    }

    /**
     * Invalida memória e cache (chamado nos eventos de StatusDefinition/StatusTransition).
     */
    public function flush(): void
    {
        $this->definitions = null;
        $this->transitions = null;

        Cache::forever($this->versionKey(), $this->version() + 1);
    }

    public function workflowColumnsReady(): bool
    {
        return $this->workflowColumnsReady ??= Schema::hasTable('status_transitions');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $resolver
     * @return T
     */
    private function remember(string $segment, callable $resolver): mixed
    {
        $tenantId = function_exists('tenant') ? tenant('id') : null;

        if ($tenantId === null) {
            return $resolver();
        }

        return Cache::remember(
            "tenant:{$tenantId}:status-catalog:v{$this->version()}:{$segment}",
            self::CACHE_TTL_SECONDS,
            $resolver,
        );
    }

    private function version(): int
    {
        return (int) Cache::get($this->versionKey(), 1);
    }

    private function versionKey(): string
    {
        $tenantId = function_exists('tenant') ? (tenant('id') ?? 'central') : 'central';

        return "tenant:{$tenantId}:status-catalog:version";
    }

    private function key(EntityType|string $entityType): string
    {
        return $entityType instanceof EntityType ? $entityType->value : $entityType;
    }
}
