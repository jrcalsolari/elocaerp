<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\EntityType;
use App\Support\Status\StatusBehaviorResolver;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Comportamento comum: bloqueio por status_definitions.blocks_editing e padrões vazios.
 */
abstract class AbstractInboundTarget implements InboundTarget
{
    public function children(): array
    {
        return [];
    }

    public function essentialFields(): array
    {
        return [];
    }

    public function hiddenFields(): array
    {
        return ['custom_fields', '_relation_entity'];
    }

    public function inferredFields(): array
    {
        return [];
    }

    public function defaults(): array
    {
        return [];
    }

    public function forcedValues(): array
    {
        return [];
    }

    public function updateRequest(): string
    {
        return $this->storeRequest();
    }

    public function updateRouteParameter(): ?string
    {
        return null;
    }

    public function validationRouteName(bool $updating): ?string
    {
        return null;
    }

    public function preparePayload(array $payload, ?Model $existing): array
    {
        return $payload;
    }

    public function indexRoute(): ?string
    {
        return null;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Tipo de entidade em status_definitions usado para checar blocks_editing.
     */
    protected function statusEntityType(): ?EntityType
    {
        return null;
    }

    public function lockReason(Model $record): ?string
    {
        $entityType = $this->statusEntityType();
        $status = $record->getAttribute('status');

        if ($entityType === null || $status === null) {
            return null;
        }

        $statusKey = $status instanceof BackedEnum ? (string) $status->value : (string) $status;
        $resolver = app(StatusBehaviorResolver::class);

        if (! $resolver->recordBlocksEditing($record, $entityType)) {
            return null;
        }

        $label = $resolver->definitionForRecord($record)?->label ?? $resolver->definition($entityType, $statusKey)?->label ?? $statusKey;

        return "Situação \"{$label}\" não permite alteração.";
    }

    public function recordLabel(Model $record): string
    {
        foreach (['number', 'name', 'description'] as $attribute) {
            $value = $record->getAttribute($attribute);
            if (filled($value)) {
                return (string) $value;
            }
        }

        return (string) $record->getKey();
    }
}
