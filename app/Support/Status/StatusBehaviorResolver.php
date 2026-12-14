<?php

namespace App\Support\Status;

use App\Enums\EntityType;
use App\Enums\StatusCapability;
use App\Enums\StatusCategory;
use App\Models\StatusDefinition;
use Illuminate\Database\Eloquent\Model;

/**
 * Ponto único para as perguntas de comportamento de uma situação:
 * "afeta estoque?", "gera financeiro?", "bloqueia edição?", "aparece na listagem?".
 *
 * Junta as capacidades do estado base (código) com os comportamentos configurados na situação.
 * Enquanto o backfill não rodou (situação sem estado base reconhecido), usa as flags legadas.
 */
class StatusBehaviorResolver
{
    public function __construct(
        private readonly StatusModuleRegistry $modules,
        private readonly StatusCatalogRepository $catalog,
    ) {}

    /**
     * Situação efetiva de um registro: status_definition_id quando coerente com a base gravada;
     * senão a situação padrão da base.
     */
    public function definitionForRecord(Model $record): ?StatusDefinition
    {
        $entityType = $this->modules->entityTypeForRecord($record);

        if ($entityType === null) {
            return null;
        }

        $statusKey = $this->statusKeyOf($record);
        $chosen = $this->catalog->findById($record->getAttribute('status_definition_id'));

        if ($chosen !== null
            && $chosen->entityTypeValue() === $entityType->value
            && ($statusKey === null || $chosen->baseKey() === $statusKey || $chosen->key === $statusKey)) {
            return $chosen;
        }

        return $this->definition($entityType, $statusKey);
    }

    /**
     * Situação por chave: aceita a chave da situação ou a chave do estado base.
     */
    public function definition(EntityType|string $entityType, ?string $key): ?StatusDefinition
    {
        if ($key === null || $key === '') {
            return null;
        }

        return $this->catalog->find($entityType, $key, activeOnly: false)
            ?? $this->catalog->baseDefault($entityType, $key);
    }

    public function baseState(EntityType|string $entityType, ?string $key): ?BaseState
    {
        $module = $this->modules->find($entityType);

        if ($module === null || $key === null || $key === '') {
            return null;
        }

        $definition = $this->catalog->find($entityType, $key, activeOnly: false);

        return $module->baseState($definition?->baseKey() ?? $key);
    }

    public function hasCapability(EntityType|string $entityType, ?string $key, StatusCapability $capability): bool
    {
        return (bool) $this->baseState($entityType, $key)?->has($capability);
    }

    public function category(EntityType|string $entityType, ?string $key): ?StatusCategory
    {
        return $this->baseState($entityType, $key)?->category;
    }

    public function affectsStock(EntityType|string $entityType, ?string $key): bool
    {
        $base = $this->baseState($entityType, $key);

        if ($base === null) {
            return (bool) $this->definition($entityType, $key)?->affects_stock;
        }

        return $base->has(StatusCapability::MovesStock) || $base->has(StatusCapability::ReservesStock);
    }

    public function affectsFinancial(EntityType|string $entityType, ?string $key): bool
    {
        $base = $this->baseState($entityType, $key);

        if ($base === null) {
            return (bool) $this->definition($entityType, $key)?->affects_financial;
        }

        return $base->has(StatusCapability::PostsFinancial) || $base->has(StatusCapability::SettlesFinancial);
    }

    public function blocksEditing(EntityType|string $entityType, ?string $key): bool
    {
        $definition = $this->definition($entityType, $key);

        return $this->definitionBlocksEditing($entityType, $definition, $key);
    }

    /**
     * @param  EntityType|null  $fallbackEntityType  Módulo a usar quando o model não está no registry.
     */
    public function recordBlocksEditing(Model $record, ?EntityType $fallbackEntityType = null): bool
    {
        $entityType = $this->modules->entityTypeForRecord($record);

        if ($entityType === null) {
            return $fallbackEntityType !== null && $this->blocksEditing($fallbackEntityType, $this->statusKeyOf($record));
        }

        return $this->definitionBlocksEditing($entityType, $this->definitionForRecord($record), $this->statusKeyOf($record));
    }

    public function showInListing(EntityType|string $entityType, ?string $key): bool
    {
        $definition = $this->definition($entityType, $key);
        $base = $this->baseState($entityType, $key);

        if ($definition === null) {
            return ! (bool) $base?->has(StatusCapability::HiddenFromDefaultListing);
        }

        if ($base === null) {
            return (bool) ($definition->show_in_listing ?? true);
        }

        return (bool) $definition->behaviorValue('show_in_listing');
    }

    /**
     * Chaves (situação e base) que travam a edição no módulo — para filtros em consulta.
     *
     * @return list<string>
     */
    public function lockedKeys(EntityType|string $entityType): array
    {
        return $this->catalog->forEntity($entityType, activeOnly: false)
            ->filter(fn (StatusDefinition $definition) => $this->definitionBlocksEditing($entityType, $definition, $definition->key))
            ->flatMap(fn (StatusDefinition $definition) => [$definition->key, $definition->baseKey()])
            ->unique()
            ->values()
            ->all();
    }

    private function definitionBlocksEditing(EntityType|string $entityType, ?StatusDefinition $definition, ?string $key): bool
    {
        $base = $definition !== null
            ? $this->modules->find($entityType)?->baseState($definition->baseKey())
            : $this->baseState($entityType, $key);

        if ($base?->has(StatusCapability::LocksEditing)) {
            return true;
        }

        if ($definition === null) {
            return false;
        }

        if ($base === null) {
            return (bool) $definition->blocks_editing;
        }

        return (bool) $definition->behaviorValue('blocks_editing');
    }

    private function statusKeyOf(Model $record): ?string
    {
        $status = $record->getAttribute('status');

        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return $status === null ? null : (string) $status;
    }
}
