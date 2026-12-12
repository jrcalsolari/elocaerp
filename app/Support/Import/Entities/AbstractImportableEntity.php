<?php

declare(strict_types=1);

namespace App\Support\Import\Entities;

use App\Enums\EntityType;
use App\Services\Status\StatusDefinitionService;
use App\Support\Import\ImportableEntity;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Padrões comuns: nada escondido/forçado e bloqueio de alteração pela situação (status_definitions.blocks_editing).
 */
abstract class AbstractImportableEntity implements ImportableEntity
{
    public function table(): string
    {
        $model = $this->modelClass();

        return (new $model)->getTable();
    }

    public function displayColumn(): string
    {
        return 'name';
    }

    public function hiddenFields(): array
    {
        return [];
    }

    public function essentialFields(): array
    {
        return [];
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

    public function attributeLabels(): array
    {
        return [];
    }

    public function preparePayload(array $payload, ?Model $existing): array
    {
        return $payload;
    }

    public function statusEntity(): ?EntityType
    {
        return null;
    }

    public function customFieldEntity(): ?string
    {
        return null;
    }

    public function lockReason(Model $record): ?string
    {
        $entityType = $this->statusEntity();
        $status = $record->getAttribute('status');

        if ($entityType === null || $status === null) {
            return null;
        }

        $key = $status instanceof BackedEnum ? (string) $status->value : (string) $status;
        $definition = app(StatusDefinitionService::class)->find($entityType, $key);

        return $definition !== null && $definition->blocks_editing
            ? "Situação \"{$definition->label}\" não permite alteração."
            : null;
    }
}
