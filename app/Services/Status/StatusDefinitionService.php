<?php

namespace App\Services\Status;

use App\Enums\EntityType;
use App\Models\StatusDefinition;

class StatusDefinitionService
{
    public function find(EntityType $entityType, string $key): ?StatusDefinition
    {
        return StatusDefinition::query()
            ->where('entity_type', $entityType)
            ->where('key', $key)
            ->where('is_active', true)
            ->first();
    }

    public function affectsFinancial(EntityType $entityType, string $key): bool
    {
        return (bool) $this->find($entityType, $key)?->affects_financial;
    }

    public function affectsStock(EntityType $entityType, string $key): bool
    {
        return (bool) $this->find($entityType, $key)?->affects_stock;
    }

    public function blocksEditing(EntityType $entityType, string $key): bool
    {
        return (bool) $this->find($entityType, $key)?->blocks_editing;
    }

    /**
     * @return array<int, array{value: string, label: string, color: string|null, is_default: bool}>
     */
    public function optionsFor(EntityType $entityType): array
    {
        return StatusDefinition::query()
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['key', 'label', 'color', 'is_default'])
            ->map(fn (StatusDefinition $status) => [
                'value' => $status->key,
                'label' => $status->label,
                'color' => $status->color,
                'is_default' => (bool) $status->is_default,
            ])
            ->all();
    }
}
