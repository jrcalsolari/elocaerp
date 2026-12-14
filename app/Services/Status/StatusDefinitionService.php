<?php

namespace App\Services\Status;

use App\Enums\EntityType;
use App\Enums\StatusCapability;
use App\Events\Realtime\StatusCatalogUpdated;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Support\Status\BaseState;
use App\Support\Status\StatusBehavior;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Situações do tenant: cadastro (validado pelo módulo do código) e respostas de comportamento.
 * As respostas vêm do StatusBehaviorResolver (capacidades do estado base + comportamentos da
 * situação) e as leituras do catálogo em cache.
 */
class StatusDefinitionService
{
    public function __construct(
        private readonly StatusCatalogRepository $catalog,
        private readonly StatusBehaviorResolver $behaviors,
    ) {}

    public function find(EntityType $entityType, string $key): ?StatusDefinition
    {
        return $this->catalog->find($entityType, $key);
    }

    public function affectsFinancial(EntityType $entityType, string $key): bool
    {
        return $this->behaviors->affectsFinancial($entityType, $key);
    }

    public function affectsStock(EntityType $entityType, string $key): bool
    {
        return $this->behaviors->affectsStock($entityType, $key);
    }

    public function blocksEditing(EntityType $entityType, string $key): bool
    {
        return $this->behaviors->blocksEditing($entityType, $key);
    }

    /**
     * @return array<int, array{value: string, label: string, color: string|null, is_default: bool}>
     */
    public function optionsFor(EntityType $entityType): array
    {
        return $this->catalog->forEntity($entityType)
            ->map(fn (StatusDefinition $status) => [
                'value' => $status->key,
                'label' => $status->label,
                'color' => $status->color,
                'is_default' => (bool) ($status->is_initial || $status->is_default),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): StatusDefinition
    {
        $module = $this->moduleOrFail((string) $data['entity_type']);

        if (! $module->allowsCustomSituations()) {
            throw ValidationException::withMessages([
                'entity_type' => "O módulo \"{$module->label()}\" usa só as situações do sistema (é possível renomear e mudar a cor).",
            ]);
        }

        $base = $this->baseOrFail($module, (string) ($data['base_status'] ?? ''));

        return DB::transaction(function () use ($data, $module, $base) {
            $definition = StatusDefinition::query()->create([
                'entity_type' => $module->entityType()->value,
                'key' => $this->uniqueKey($module, (string) ($data['key'] ?? ''), (string) $data['label']),
                'base_status' => $base->key,
                'category' => $base->category->value,
                'is_system' => false,
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'color' => $data['color'] ?? $base->resolvedColor(),
                'icon' => $data['icon'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? $this->nextSortOrder($module)),
                'behaviors' => $this->cleanBehaviors($module, $base, (array) ($data['behaviors'] ?? [])),
            ]);

            app(StatusWorkflowProvisioner::class)->seedTransitionsForDefinition($definition);
            $this->applyFlags($definition, $data);
            $this->syncLegacyColumns($definition);
            $this->announce();

            return $definition->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(StatusDefinition $definition, array $data): StatusDefinition
    {
        $module = $this->moduleOrFail($definition->entityTypeValue());
        $base = $definition->baseState() ?? $module->initialBase();

        return DB::transaction(function () use ($definition, $data, $module, $base) {
            if (array_key_exists('base_status', $data) && $data['base_status'] !== null && $data['base_status'] !== $definition->baseKey()) {
                $base = $this->changeBase($module, $definition, (string) $data['base_status']);
            }

            $definition->fill(array_intersect_key($data, array_flip(['label', 'description', 'color', 'icon', 'is_active', 'sort_order'])));

            if (array_key_exists('behaviors', $data)) {
                $definition->behaviors = $this->cleanBehaviors($module, $base, (array) $data['behaviors']);
            }

            if ($definition->is_system && $definition->isDirty('is_active') && ! $definition->is_active && $definition->is_initial) {
                throw ValidationException::withMessages(['is_active' => 'A situação inicial do módulo não pode ser desativada. Escolha outra situação inicial antes.']);
            }

            $definition->needs_review = false;
            $definition->save();

            $this->applyFlags($definition, $data);
            $this->syncLegacyColumns($definition);
            $this->announce();

            return $definition->fresh();
        });
    }

    /**
     * Torna a situação a inicial do módulo (troca atômica).
     */
    public function makeInitial(StatusDefinition $definition): void
    {
        $base = $definition->baseState();

        if ($base !== null && ($base->isTerminal() || $base->isSystemOnly())) {
            throw ValidationException::withMessages(['is_initial' => 'Uma situação final ou definida pelo sistema não pode ser a inicial.']);
        }

        DB::transaction(function () use ($definition) {
            StatusDefinition::query()
                ->where('entity_type', $definition->entityTypeValue())
                ->where('id', '!=', $definition->getKey())
                ->update(['is_initial' => false, 'is_default' => false]);

            $definition->update(['is_initial' => true, 'is_default' => true, 'is_active' => true]);
        });

        $this->catalog->flush();
        $this->announce();
    }

    /**
     * Torna a situação a padrão do seu estado base (usada quando o sistema leva o registro à base).
     */
    public function makeBaseDefault(StatusDefinition $definition): void
    {
        DB::transaction(function () use ($definition) {
            StatusDefinition::query()
                ->where('entity_type', $definition->entityTypeValue())
                ->where('base_status', $definition->baseKey())
                ->where('id', '!=', $definition->getKey())
                ->update(['is_base_default' => false]);

            $definition->update(['is_base_default' => true]);
        });

        $this->catalog->flush();
        $this->announce();
    }

    /**
     * @param  list<string>  $orderedIds
     */
    public function reorder(string $entityType, array $orderedIds): void
    {
        DB::transaction(function () use ($entityType, $orderedIds) {
            foreach (array_values($orderedIds) as $index => $id) {
                StatusDefinition::query()
                    ->where('entity_type', $entityType)
                    ->whereKey($id)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        $this->catalog->flush();
        $this->announce();
    }

    /**
     * Exclui a situação; se houver registros nela, eles vão para $migrateTo (mesmo estado base).
     */
    public function delete(StatusDefinition $definition, ?StatusDefinition $migrateTo = null): void
    {
        if ($definition->is_system) {
            throw ValidationException::withMessages(['delete' => "\"{$definition->label}\" é uma situação do sistema: pode ser renomeada ou desativada, mas não excluída."]);
        }

        $inUse = $this->usageCount($definition);

        if ($inUse > 0 && $migrateTo === null) {
            throw ValidationException::withMessages(['migrate_to' => "{$inUse} registro(s) estão em \"{$definition->label}\". Escolha para qual situação movê-los."]);
        }

        if ($migrateTo !== null && ($migrateTo->entityTypeValue() !== $definition->entityTypeValue() || $migrateTo->baseKey() !== $definition->baseKey() || $migrateTo->is($definition))) {
            throw ValidationException::withMessages(['migrate_to' => 'Escolha outra situação do mesmo módulo e do mesmo estado do sistema.']);
        }

        DB::transaction(function () use ($definition, $migrateTo) {
            if ($migrateTo !== null) {
                $this->moveRecords($definition, $migrateTo);
            }

            if ($definition->is_initial) {
                $replacement = $migrateTo ?? $this->catalog->baseDefault($definition->entityTypeValue(), $definition->baseKey());
                $replacement?->update(['is_initial' => true, 'is_default' => true]);
            }

            if ($definition->is_base_default) {
                $replacement = $migrateTo ?? StatusDefinition::query()
                    ->where('entity_type', $definition->entityTypeValue())
                    ->where('key', $definition->baseKey())
                    ->first();
                $replacement?->update(['is_base_default' => true]);
            }

            $definition->delete();
        });

        $this->announce();
    }

    /**
     * Quantos registros estão nesta situação.
     */
    public function usageCount(StatusDefinition $definition): int
    {
        $module = $definition->module();
        $table = $module?->recordTable();

        if ($table === null || ! Schema::hasColumn($table, 'status_definition_id')) {
            return 0;
        }

        return $module->scopeRecords(DB::table($table))->where('status_definition_id', $definition->getKey())->count();
    }

    /**
     * Contagem de registros por situação para várias situações de uma vez (listagem).
     *
     * @param  iterable<StatusDefinition>  $definitions
     * @return array<string, int> id => registros
     */
    public function usageCounts(iterable $definitions): array
    {
        $ids = collect($definitions)->groupBy(fn (StatusDefinition $definition) => $definition->entityTypeValue());
        $counts = [];

        foreach ($ids as $entityType => $group) {
            $module = $this->registry()->find((string) $entityType);
            $table = $module?->recordTable();

            if ($table === null || ! Schema::hasColumn($table, 'status_definition_id')) {
                continue;
            }

            $rows = $module->scopeRecords(DB::table($table))
                ->whereIn('status_definition_id', $group->map(fn (StatusDefinition $definition) => $definition->getKey())->all())
                ->select('status_definition_id', DB::raw('COUNT(*) as total'))
                ->groupBy('status_definition_id')
                ->pluck('total', 'status_definition_id');

            foreach ($rows as $id => $total) {
                $counts[(string) $id] = (int) $total;
            }
        }

        return $counts;
    }

    /**
     * Esquema dos módulos para a tela (estados base, capacidades e comportamentos configuráveis).
     *
     * @return list<array<string, mixed>>
     */
    public function modulesSchema(): array
    {
        return collect($this->registry()->configurable())
            ->map(fn (StatusModuleDefinition $module) => [
                'entity_type' => $module->entityType()->value,
                'label' => $module->label(),
                'group' => $module->group(),
                'workflow_editable' => $module->workflowEditable(),
                'allows_custom' => $module->allowsCustomSituations(),
                'bases' => array_map(fn (BaseState $base) => [
                    ...$base->toArray(),
                    'behavior_keys' => array_values(array_map(
                        fn (StatusBehavior $behavior) => $behavior->key,
                        array_filter($module->behaviors(), fn (StatusBehavior $behavior) => $behavior->appliesTo($base)),
                    )),
                    'locked_behaviors' => (object) collect($module->behaviors())
                        ->filter(fn (StatusBehavior $behavior) => $behavior->isLockedFor($base))
                        ->mapWithKeys(fn (StatusBehavior $behavior) => [$behavior->key => $behavior->lockedValue])
                        ->all(),
                ], $module->baseStates()),
                'behaviors' => array_map(fn (StatusBehavior $behavior) => $behavior->toArray(), $module->behaviors()),
            ])
            ->values()
            ->all();
    }

    private function changeBase(StatusModuleDefinition $module, StatusDefinition $definition, string $baseKey): BaseState
    {
        if ($definition->is_system) {
            throw ValidationException::withMessages(['base_status' => 'Situações do sistema não mudam de estado base.']);
        }

        $base = $this->baseOrFail($module, $baseKey);
        $inUse = $this->usageCount($definition);

        if ($inUse > 0 && ! $definition->needs_review) {
            throw ValidationException::withMessages([
                'base_status' => "{$inUse} registro(s) estão nesta situação. Crie uma nova situação com o outro estado ou mova os registros antes.",
            ]);
        }

        if ($inUse > 0) {
            $table = (string) $module->recordTable();
            $module->scopeRecords(DB::table($table))
                ->where('status_definition_id', $definition->getKey())
                ->update(['status' => $base->key]);
        }

        $definition->base_status = $base->key;
        $definition->category = $base->category->value;

        StatusTransition::query()
            ->where(fn ($query) => $query->where('from_status_definition_id', $definition->getKey())->orWhere('to_status_definition_id', $definition->getKey()))
            ->delete();

        $definition->save();
        app(StatusWorkflowProvisioner::class)->seedTransitionsForDefinition($definition);

        return $base;
    }

    private function moveRecords(StatusDefinition $from, StatusDefinition $to): void
    {
        $module = $from->module();
        $table = $module?->recordTable();

        if ($table === null) {
            return;
        }

        $module->scopeRecords(DB::table($table))
            ->where('status_definition_id', $from->getKey())
            ->update(['status_definition_id' => $to->getKey(), 'status' => $to->baseKey()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyFlags(StatusDefinition $definition, array $data): void
    {
        if (! empty($data['is_initial']) && ! $definition->is_initial) {
            $this->makeInitial($definition);
        }

        if (! empty($data['is_base_default']) && ! $definition->is_base_default) {
            $this->makeBaseDefault($definition);
        }
    }

    /**
     * Mantém as colunas antigas espelhando o comportamento efetivo (rollback seguro e leitores externos).
     */
    private function syncLegacyColumns(StatusDefinition $definition): void
    {
        $definition->refresh();
        $base = $definition->baseState();

        $definition->forceFill([
            'is_default' => (bool) $definition->is_initial,
            'affects_stock' => (bool) ($base?->has(StatusCapability::MovesStock) || $base?->has(StatusCapability::ReservesStock)),
            'affects_financial' => (bool) ($base?->has(StatusCapability::PostsFinancial) || $base?->has(StatusCapability::SettlesFinancial)),
            'blocks_editing' => (bool) $definition->behaviorValue('blocks_editing'),
            'show_in_listing' => $definition->behaviorValue('show_in_listing') !== false,
        ])->saveQuietly();

        $this->catalog->flush();
    }

    /**
     * @param  array<string, mixed>  $behaviors
     * @return array<string, mixed>
     */
    private function cleanBehaviors(StatusModuleDefinition $module, BaseState $base, array $behaviors): array
    {
        $clean = [];

        foreach ($behaviors as $key => $value) {
            $behavior = $module->behavior((string) $key);

            if ($behavior === null || ! $behavior->appliesTo($base) || $behavior->isLockedFor($base)) {
                continue;
            }

            $cast = $behavior->cast($value);

            if ($cast !== null && $cast !== $behavior->default) {
                $clean[$behavior->key] = $cast;
            }
        }

        return $clean;
    }

    private function uniqueKey(StatusModuleDefinition $module, string $requested, string $label): string
    {
        $key = Str::of($requested !== '' ? $requested : $label)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(40, '')->toString();
        $key = $key !== '' ? $key : 'situacao';
        $candidate = $key;
        $suffix = 2;

        while (StatusDefinition::query()->where('entity_type', $module->entityType()->value)->where('key', $candidate)->exists()) {
            if ($requested !== '') {
                throw ValidationException::withMessages(['key' => 'Já existe uma situação com esta chave neste módulo.']);
            }

            $candidate = $key.'_'.$suffix++;
        }

        return $candidate;
    }

    private function nextSortOrder(StatusModuleDefinition $module): int
    {
        return (int) StatusDefinition::query()->where('entity_type', $module->entityType()->value)->max('sort_order') + 1;
    }

    private function moduleOrFail(string $entityType): StatusModuleDefinition
    {
        $module = $this->registry()->find($entityType);

        if ($module === null || $module->isLegacy()) {
            throw ValidationException::withMessages(['entity_type' => 'Módulo inválido.']);
        }

        return $module;
    }

    private function baseOrFail(StatusModuleDefinition $module, string $baseKey): BaseState
    {
        $base = $module->baseState($baseKey);

        if ($base === null) {
            throw ValidationException::withMessages(['base_status' => 'Escolha o que esta situação representa no sistema.']);
        }

        return $base;
    }

    private function registry(): StatusModuleRegistry
    {
        return app(StatusModuleRegistry::class);
    }

    private function announce(): void
    {
        $tenantId = tenant('id');

        if ($tenantId === null) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => event(new StatusCatalogUpdated((string) $tenantId, ['at' => now()->toIso8601String()])), report: false));
    }
}
