<?php

namespace App\Support\CustomField;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\CustomFieldDefinition;
use App\Services\CustomField\CustomFieldService;
use Carbon\Carbon;

final class EntityCustomFieldColumns
{
    public function __construct(
        private readonly CustomFieldService $customFields,
    ) {}

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $baseFields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public function tqlFields(EntityType|string $entityType, array $baseFields, ?FormRequiredScope $scope = null): array
    {
        return $this->customFields->injectTqlFields($entityType, $baseFields, $scope);
    }

    /**
     * @param  array<string, string>  $baseLabels
     * @return array<string, string>
     */
    public function tqlLabels(EntityType|string $entityType, array $baseLabels, ?FormRequiredScope $scope = null): array
    {
        return $this->customFields->mergeTqlLabels($entityType, $baseLabels, $scope);
    }

    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $static
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public function appendColumnDefinitions(array $static, EntityType|string $entityType, ?FormRequiredScope $scope = null): array
    {
        $existing = collect($static)->pluck('key')->flip();

        foreach ($this->customFields->getDefinitions($entityType, $scope) as $definition) {
            $key = 'cf_'.$definition->key;
            if ($existing->has($key)) {
                continue;
            }

            $static[] = [
                'key' => $key,
                'label' => $definition->label,
                'default' => false,
            ];
        }

        return $static;
    }

    /**
     * @param  array<string, mixed>|null  $customFields
     */
    public function mapCell(?array $customFields, string $cfKey, ?CustomFieldDefinition $definition = null): string
    {
        if ($customFields === null) {
            return '';
        }

        $fieldKey = str_starts_with($cfKey, 'cf_') ? substr($cfKey, 3) : $cfKey;
        $raw = $customFields[$fieldKey] ?? null;

        if ($raw === null || $raw === '') {
            return '';
        }

        $type = $definition?->type ?? 'text';

        return match ($type) {
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? 'Sim' : 'Não',
            'date' => $this->formatDateValue($raw),
            'datetime' => $this->formatDateTimeValue($raw),
            'number', 'currency' => is_numeric($raw)
                ? number_format((float) $raw, $type === 'currency' ? 2 : 4, ',', '.')
                : (string) $raw,
            default => (string) $raw,
        };
    }

    private function formatDateValue(mixed $value): string
    {
        try {
            return Carbon::parse((string) $value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function formatDateTimeValue(mixed $value): string
    {
        try {
            return Carbon::parse((string) $value)->format('d/m/Y H:i');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
