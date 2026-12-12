<?php

namespace App\Services\Status;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Support\Collection;

class StatusService
{
    /**
     * @return Collection<int, StatusDefinition>
     */
    public function getDefinitions(EntityType|string $entityType): Collection
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return StatusDefinition::query()
            ->where('entity_type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    public function getDefault(EntityType|string $entityType): ?StatusDefinition
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return StatusDefinition::query()
            ->where('entity_type', $type)
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();
    }

    public function isValid(EntityType|string $entityType, string $statusKey): bool
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return StatusDefinition::query()
            ->where('entity_type', $type)
            ->where('key', $statusKey)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Catálogos compartilhados com o frontend (Inertia).
     * Opções de formulário: sort_order < 10 (situações de negócio).
     * Demais (sort_order >= 10) aparecem na listagem/badge.
     *
     * @return array<string, array{options: list<array{value: string, label: string, color: ?string}>, formOptions: list<array{value: string, label: string}>, labels: array<string, string>, tones: array<string, string>, default: ?string}>
     */
    public function sharedCatalogs(): array
    {
        return StatusDefinition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (StatusDefinition $status) => $status->entity_type instanceof EntityType
                ? $status->entity_type->value
                : (string) $status->entity_type)
            ->map(function ($items) {
                $options = $items->map(fn (StatusDefinition $status) => [
                    'value' => $status->key,
                    'label' => $status->label,
                    'color' => $status->color,
                ])->values()->all();

                $formOptions = $items
                    ->filter(fn (StatusDefinition $status) => (int) $status->sort_order < 10)
                    ->map(fn (StatusDefinition $status) => [
                        'value' => $status->key,
                        'label' => $status->label,
                    ])
                    ->values()
                    ->all();

                $default = $items->firstWhere('is_default', true)?->key
                    ?? ($formOptions[0]['value'] ?? $items->first()?->key);

                return [
                    'options' => $options,
                    'formOptions' => $formOptions !== [] ? $formOptions : $options,
                    'labels' => $items->pluck('label', 'key')->all(),
                    'tones' => $items->pluck('color', 'key')->all(),
                    'default' => $default,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function tqlCatalog(EntityType|string $entityType): array
    {
        return $this->getDefinitions($entityType)
            ->map(fn (StatusDefinition $status) => [
                'id' => $status->key,
                'name' => $status->label,
            ])
            ->values()
            ->all();
    }
}
