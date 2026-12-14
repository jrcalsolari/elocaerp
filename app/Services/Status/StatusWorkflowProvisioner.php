<?php

namespace App\Services\Status;

use App\Enums\StatusCapability;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Support\Status\BaseState;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mantém o catálogo do tenant em sintonia com os módulos do código (idempotente):
 * - garante uma situação de sistema por estado base (sem sobrescrever rótulo/cor do tenant);
 * - liga situações antigas do tenant a um estado base (provisório, marcado para revisão);
 * - converte as flags legadas (blocks_editing, show_in_listing) em comportamentos;
 * - garante uma situação inicial por módulo e uma situação padrão por estado base;
 * - semeia as transições do sistema na primeira vez (workflow equivalente ao comportamento anterior).
 */
class StatusWorkflowProvisioner
{
    public function __construct(
        private readonly StatusModuleRegistry $modules,
        private readonly StatusCatalogRepository $catalog,
    ) {}

    /**
     * @return array<string, array{created: int, linked: int, needs_review: list<string>, transitions: int}>
     */
    public function provision(?string $entityType = null): array
    {
        $report = [];

        foreach ($this->modules->all() as $type => $module) {
            if ($entityType !== null && $entityType !== $type) {
                continue;
            }

            $report[$type] = DB::transaction(fn () => $this->provisionModule($module));
        }

        $this->catalog->flush();

        return $report;
    }

    /**
     * @return array{created: int, linked: int, needs_review: list<string>, transitions: int}
     */
    public function provisionModule(StatusModuleDefinition $module): array
    {
        $type = $module->entityType()->value;
        $created = 0;
        $linked = 0;
        $needsReview = [];

        foreach ($module->baseStates() as $base) {
            $definition = StatusDefinition::query()->where('entity_type', $type)->where('key', $base->key)->first();

            if ($definition === null) {
                StatusDefinition::query()->create([
                    'entity_type' => $type,
                    'key' => $base->key,
                    'base_status' => $base->key,
                    'category' => $base->category->value,
                    'is_system' => true,
                    'label' => $base->label,
                    'description' => $base->description !== '' ? $base->description : null,
                    'color' => $base->resolvedColor(),
                    'is_active' => ! $module->isLegacy(),
                    'is_default' => false,
                    'sort_order' => $base->sortOrder,
                    'behaviors' => [],
                ]);
                $created++;

                continue;
            }

            $definition->fill([
                'base_status' => $base->key,
                'category' => $base->category->value,
                'is_system' => true,
                'needs_review' => false,
            ]);

            if ($definition->behaviors === null) {
                $definition->behaviors = $this->behaviorsFromLegacyFlags($module, $base, $definition);
            }

            if ($module->isLegacy()) {
                $definition->is_active = false;
            }

            $definition->save();
        }

        $baseKeys = array_map(fn (BaseState $base) => $base->key, $module->baseStates());

        $custom = StatusDefinition::query()
            ->where('entity_type', $type)
            ->whereNotIn('key', $baseKeys)
            ->get();

        foreach ($custom as $definition) {
            $base = $definition->base_status !== null ? $module->baseState($definition->base_status) : null;

            if ($base === null) {
                $base = $this->inferBase($module, $definition);
                $definition->base_status = $base->key;
                $definition->needs_review = true;
                $needsReview[] = $definition->key;
                $linked++;
            }

            $definition->category = $base->category->value;
            $definition->is_system = false;

            if ($definition->behaviors === null) {
                $definition->behaviors = $this->behaviorsFromLegacyFlags($module, $base, $definition);
            }

            $definition->save();
        }

        $this->ensureDefaults($module);

        $transitions = $module->workflowEditable() && ! $module->isLegacy()
            ? $this->seedTransitions($module)
            : 0;

        return ['created' => $created, 'linked' => $linked, 'needs_review' => $needsReview, 'transitions' => $transitions];
    }

    /**
     * Transições padrão de uma situação recém-criada: as mesmas do seu estado base
     * (sai para onde a base sai; entra de onde a base entra; livre dentro da mesma base).
     */
    public function seedTransitionsForDefinition(StatusDefinition $definition): int
    {
        $module = $definition->module();

        if ($module === null || ! $module->workflowEditable()) {
            return 0;
        }

        $definitions = StatusDefinition::query()->where('entity_type', $definition->entityTypeValue())->get();
        $created = 0;

        foreach ($definitions as $other) {
            if ($other->is($definition)) {
                continue;
            }

            $created += $this->createEdgeIfAllowed($module, $definition, $other);
            $created += $this->createEdgeIfAllowed($module, $other, $definition);
        }

        return $created;
    }

    private function seedTransitions(StatusModuleDefinition $module): int
    {
        $type = $module->entityType()->value;

        if (StatusTransition::query()->where('entity_type', $type)->exists()) {
            return 0;
        }

        $definitions = StatusDefinition::query()->where('entity_type', $type)->where('is_active', true)->get();
        $created = 0;

        foreach ($definitions as $from) {
            foreach ($definitions as $to) {
                if ($from->is($to)) {
                    continue;
                }

                $created += $this->createEdgeIfAllowed($module, $from, $to);
            }
        }

        return $created;
    }

    /**
     * Por que o motor não suporta esta transição (null = suportada). Usado no seed e no editor de fluxo.
     */
    public function unsupportedReason(StatusModuleDefinition $module, StatusDefinition $from, StatusDefinition $to): ?string
    {
        $fromBase = $module->baseState($from->baseKey());
        $toBase = $module->baseState($to->baseKey());

        if ($fromBase === null || $toBase === null) {
            return 'A situação ainda não tem um estado do sistema definido.';
        }

        if ($from->is($to)) {
            return 'Origem e destino são a mesma situação.';
        }

        if ($fromBase->key === $toBase->key) {
            return $fromBase->isTerminal()
                ? "\"{$fromBase->label}\" é um estado final: o registro não muda mais de situação."
                : null;
        }

        if ($toBase->isSystemOnly()) {
            return "\"{$toBase->label}\" é definido pelo sistema (ex.: ao expedir ou faturar), não por uma ação manual.";
        }

        if (! $fromBase->allowsTransitionTo($toBase->key)) {
            return "O sistema não permite ir de \"{$fromBase->label}\" para \"{$toBase->label}\".";
        }

        return null;
    }

    private function createEdgeIfAllowed(StatusModuleDefinition $module, StatusDefinition $from, StatusDefinition $to): int
    {
        if ($this->unsupportedReason($module, $from, $to) !== null) {
            return 0;
        }

        $fromBase = $module->baseState($from->baseKey());
        $toBase = $module->baseState($to->baseKey());
        $sameBase = $fromBase->key === $toBase->key;

        $transition = StatusTransition::query()->firstOrCreate(
            [
                'from_status_definition_id' => $from->getKey(),
                'to_status_definition_id' => $to->getKey(),
            ],
            [
                'entity_type' => $module->entityType()->value,
                'is_system' => $from->is_system && $to->is_system,
                'is_active' => true,
                'requires_confirmation' => $toBase->category->isTerminal() && ! $sameBase,
                'sort_order' => $toBase->sortOrder,
            ],
        );

        return $transition->wasRecentlyCreated ? 1 : 0;
    }

    private function ensureDefaults(StatusModuleDefinition $module): void
    {
        $type = $module->entityType()->value;
        /** @var Collection<int, StatusDefinition> $definitions */
        $definitions = StatusDefinition::query()->where('entity_type', $type)->orderBy('sort_order')->get();

        foreach ($module->baseStates() as $base) {
            $ofBase = $definitions->filter(fn (StatusDefinition $definition) => $definition->baseKey() === $base->key);

            if ($ofBase->isEmpty() || $ofBase->contains(fn (StatusDefinition $definition) => $definition->is_base_default)) {
                continue;
            }

            $pick = $ofBase->first(fn (StatusDefinition $definition) => $definition->key === $base->key) ?? $ofBase->first();
            $pick->update(['is_base_default' => true]);
        }

        if ($definitions->contains(fn (StatusDefinition $definition) => $definition->is_initial)) {
            return;
        }

        $initial = $definitions->first(fn (StatusDefinition $definition) => $definition->is_default && $definition->is_active)
            ?? $definitions->first(fn (StatusDefinition $definition) => $definition->key === $module->initialBase()->key)
            ?? $definitions->first();

        $initial?->update(['is_initial' => true]);
    }

    /**
     * Estado base provisório de uma situação antiga do tenant: o que melhor combina com as
     * flags legadas; sem pista, o estado inicial do módulo. Fica marcada para revisão.
     */
    private function inferBase(StatusModuleDefinition $module, StatusDefinition $definition): BaseState
    {
        $candidates = array_values(array_filter(
            $module->baseStates(),
            fn (BaseState $base) => ! $base->isSystemOnly() && ! $base->isTerminal(),
        ));

        if ($definition->affects_stock || $definition->affects_financial) {
            foreach ($candidates as $base) {
                if (($definition->affects_stock && $base->has(StatusCapability::MovesStock))
                    || ($definition->affects_financial && ($base->has(StatusCapability::PostsFinancial) || $base->has(StatusCapability::SettlesFinancial)))) {
                    return $base;
                }
            }
        }

        return $module->initialBase();
    }

    /**
     * @return array<string, mixed>
     */
    private function behaviorsFromLegacyFlags(StatusModuleDefinition $module, BaseState $base, StatusDefinition $definition): array
    {
        $behaviors = [];

        if ($definition->blocks_editing && ! $base->has(StatusCapability::LocksEditing)) {
            $behaviors['blocks_editing'] = true;
        }

        if ($definition->show_in_listing === false && ! $base->has(StatusCapability::HiddenFromDefaultListing)) {
            $behaviors['show_in_listing'] = false;
        }

        return array_filter($behaviors, fn ($value, string $key) => $module->behavior($key) !== null, ARRAY_FILTER_USE_BOTH);
    }
}
