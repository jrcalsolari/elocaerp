<?php

namespace App\Services\CustomField;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use Illuminate\Support\Collection;

class CustomFieldService
{
    /**
     * @return Collection<int, CustomFieldDefinition>
     */
    public function getDefinitions(
        EntityType|string $entityType,
        ?FormRequiredScope $scope = null,
    ): Collection {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        $query = CustomFieldDefinition::query()
            ->where('entity_type', $type)
            ->where('active', true)
            ->orderBy('sort_order');

        if ($scope !== null) {
            $scopes = $this->resolveScopes($entityType, $scope);
            $query->whereIn('scope', $scopes);
        }

        return $query->get();
    }

    /**
     * @return list<string>
     */
    private function resolveScopes(EntityType|string $entityType, FormRequiredScope $scope): array
    {
        $entity = $entityType instanceof EntityType ? $entityType : EntityType::from($entityType);

        if ($entity === EntityType::Partner) {
            return array_values(array_unique([
                FormRequiredScope::Generic->value,
                $scope->value,
            ]));
        }

        if ($entity === EntityType::FinancialTitle) {
            return [$scope->value];
        }

        return [$scope->value];
    }

    /**
     * @return Collection<int, CustomFieldValue>
     */
    public function getValues(EntityType|string $entityType, string $entityId): Collection
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        return CustomFieldValue::query()
            ->with('definition')
            ->where('entity_type', $type)
            ->where('entity_id', $entityId)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function saveValues(EntityType|string $entityType, string $entityId, array $values): void
    {
        $type = $entityType instanceof EntityType ? $entityType->value : $entityType;

        foreach ($values as $fieldKey => $value) {
            $definition = CustomFieldDefinition::query()
                ->where('entity_type', $type)
                ->where('key', $fieldKey)
                ->first();

            if (! $definition) {
                continue;
            }

            CustomFieldValue::query()->updateOrCreate(
                [
                    'entity_type' => $type,
                    'entity_id' => $entityId,
                    'custom_field_definition_id' => $definition->id,
                ],
                ['value' => ['raw' => $value]]
            );
        }
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public function injectTqlFields(
        EntityType|string $entityType,
        array $fields,
        ?FormRequiredScope $scope = null,
    ): array {
        foreach ($this->getDefinitions($entityType, $scope) as $definition) {
            $key = 'cf_'.$definition->key;
            $kind = match ($definition->type) {
                'number', 'currency' => 'number',
                'date', 'datetime' => 'date',
                'boolean' => 'bool',
                'select' => 'select',
                default => 'text',
            };

            $field = [
                'column' => 'custom_fields->'.$definition->key,
                'kind' => $kind,
            ];

            if ($kind === 'select' && is_array($definition->options)) {
                $field['values'] = collect($definition->options)->map(fn ($opt) => [
                    'id' => is_array($opt) ? ($opt['id'] ?? $opt['value'] ?? '') : $opt,
                    'name' => is_array($opt) ? ($opt['name'] ?? $opt['label'] ?? '') : $opt,
                ])->all();
            }

            $fields[$key] = $field;
        }

        return $fields;
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, string>
     */
    public function mergeTqlLabels(
        EntityType|string $entityType,
        array $labels,
        ?FormRequiredScope $scope = null,
    ): array {
        foreach ($this->getDefinitions($entityType, $scope) as $definition) {
            $labels['cf_'.$definition->key] = $definition->label;
        }

        return $labels;
    }
}
