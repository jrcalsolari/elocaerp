<?php

namespace App\Services\Form;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Enums\PartnerType;
use App\Models\FormFieldDefault;
use App\Support\Form\FormFieldDefaultCatalog;
use App\Support\Form\FormFieldDefaultLookupRegistry;
use App\Support\Partner\PartnerRoleFieldSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FormFieldDefaultService
{
    public function __construct(
        private readonly FormFieldDefaultCatalog $catalog,
        private readonly FormFieldDefaultLookupRegistry $lookups,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function lookupOptions(): array
    {
        return [
            'partner_origins' => $this->lookups->options('partner_origins'),
            'partner_classifications' => $this->lookups->options('partner_classifications'),
            'commercial_responsibles' => $this->lookups->options('commercial_responsibles'),
            'partner_status' => $this->lookups->options('partner_status'),
        ];
    }

    /**
     * Campos do catálogo com valores salvos por audience.
     *
     * @return list<array<string, mixed>>
     */
    public function catalog(EntityType $entity, FormRequiredScope $scope): array
    {
        $stored = $this->storedValues($entity, $scope);

        return collect($this->catalog->fieldsFor($entity, $scope))
            ->map(function (array $field) use ($stored) {
                if ($field['audienceMode'] === 'global') {
                    $field['values'] = [
                        '*' => $stored[$field['key']]['*'] ?? null,
                    ];
                } else {
                    $values = [];
                    foreach ($field['audiences'] as $audience) {
                        $values[$audience['value']] = $stored[$field['key']][$audience['value']] ?? null;
                    }
                    $field['values'] = $values;
                }

                return $field;
            })
            ->values()
            ->all();
    }

    /**
     * Valores resolvidos para o create: por tipo de pessoa + type inicial.
     *
     * @return array{initialType: ?string, byAudience: array<string, array<string, mixed>>}
     */
    public function resolvedForPartnerCreate(FormRequiredScope $scope): array
    {
        $entity = EntityType::Partner;
        $stored = $this->storedValues($entity, $scope);
        $fieldKeys = $this->catalog->fieldKeys($entity, $scope);
        $audiences = $this->catalog->audiencesFor($entity, $scope);

        $allowedTypes = $this->catalog->allowedPartnerTypeValues($scope);
        $initialType = null;
        if (isset($stored['type']['*'])) {
            $candidate = $this->normalizeStoredValue('type', $stored['type']['*'], $scope);
            if ($candidate !== null && in_array((string) $candidate, $allowedTypes, true)) {
                $initialType = (string) $candidate;
            }
        }

        if ($initialType === null) {
            $initialType = $this->systemDefaultType($scope);
        }

        $byAudience = [];
        foreach ($audiences as $audience) {
            $byAudience[$audience['value']] = $this->resolveAudiencePayload(
                $scope,
                $audience['value'],
                $stored,
                $fieldKeys,
            );
        }

        return [
            'initialType' => $initialType,
            'byAudience' => $byAudience,
        ];
    }

    /**
     * @param  list<array{field_key: string, audience: string, value: mixed|null}>  $entries
     */
    public function sync(EntityType $entity, FormRequiredScope $scope, array $entries): void
    {
        $allowedKeys = $this->catalog->fieldKeys($entity, $scope);
        $fields = collect($this->catalog->fieldsFor($entity, $scope))->keyBy('key');

        foreach ($entries as $index => $entry) {
            $key = (string) ($entry['field_key'] ?? '');
            $audience = (string) ($entry['audience'] ?? '');

            if (! in_array($key, $allowedKeys, true)) {
                throw ValidationException::withMessages([
                    "entries.{$index}.field_key" => "Campo inválido ou oculto neste escopo: {$key}",
                ]);
            }

            $field = $fields->get($key);
            $expectedAudience = ($field['audienceMode'] ?? '') === 'global' ? '*' : $audience;

            if ($field['audienceMode'] === 'global' && $audience !== '*') {
                throw ValidationException::withMessages([
                    "entries.{$index}.audience" => 'Este campo usa audience global (*).',
                ]);
            }

            if ($field['audienceMode'] === 'per_type' && $audience === '*') {
                throw ValidationException::withMessages([
                    "entries.{$index}.audience" => 'Informe o tipo de pessoa (pf, pj, etc.).',
                ]);
            }

            $value = $entry['value'] ?? null;
            if ($value === '' || $value === 'inherit') {
                continue;
            }

            $normalized = $this->normalizeIncomingValue($key, $value, $field);
            if ($normalized === null) {
                throw ValidationException::withMessages([
                    "entries.{$index}.value" => 'Valor inválido para o campo '.$key,
                ]);
            }

            if (! $this->catalog->isValidEnumValue($key, $normalized, $entity, $scope)) {
                throw ValidationException::withMessages([
                    "entries.{$index}.value" => 'Valor não permitido para '.$key,
                ]);
            }
        }

        DB::transaction(function () use ($entity, $scope, $entries, $allowedKeys, $fields) {
            FormFieldDefault::query()
                ->where('entity_type', $entity)
                ->where('scope', $scope->value)
                ->delete();

            foreach ($entries as $entry) {
                $key = (string) $entry['field_key'];
                if (! in_array($key, $allowedKeys, true)) {
                    continue;
                }

                $field = $fields->get($key);
                $audience = (string) ($entry['audience'] ?? '*');
                if ($field['audienceMode'] === 'global') {
                    $audience = '*';
                }

                $value = $entry['value'] ?? null;
                if ($value === '' || $value === 'inherit' || $value === null) {
                    continue;
                }

                $normalized = $this->normalizeIncomingValue($key, $value, $field);
                if ($normalized === null) {
                    continue;
                }

                FormFieldDefault::query()->create([
                    'entity_type' => $entity,
                    'scope' => $scope->value,
                    'field_key' => $key,
                    'audience' => $audience,
                    'value' => ['v' => $normalized],
                ]);
            }
        });
    }

    /**
     * Preenche chaves ausentes no payload de create/update de parceiro.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function mergeMissingPartnerDefaults(array $data, FormRequiredScope $scope): array
    {
        $resolved = $this->resolvedForPartnerCreate($scope);
        $type = (string) ($data['type'] ?? $resolved['initialType'] ?? 'pj');
        $defaults = $resolved['byAudience'][$type] ?? [];

        foreach ($defaults as $key => $value) {
            if ($key === 'type') {
                continue;
            }

            if (! array_key_exists($key, $data)) {
                $data[$key] = $value;
            }
        }

        if (! array_key_exists('type', $data) && $resolved['initialType'] !== null) {
            $data['type'] = $resolved['initialType'];
        }

        return $data;
    }

    public static function scopeForPartnerPayload(array $data): FormRequiredScope
    {
        $roleMap = [
            'is_lead' => FormRequiredScope::Leads,
            'is_client' => FormRequiredScope::Clients,
            'is_supplier' => FormRequiredScope::Suppliers,
            'is_carrier' => FormRequiredScope::Carriers,
            'is_employee' => FormRequiredScope::Employees,
            'is_representative' => FormRequiredScope::Representatives,
        ];

        foreach ($roleMap as $flag => $scope) {
            if (! empty($data[$flag])) {
                return $scope;
            }
        }

        if (! empty($data['roles']) && is_array($data['roles'])) {
            $first = (string) ($data['roles'][0] ?? '');
            $byKey = [
                'lead' => FormRequiredScope::Leads,
                'client' => FormRequiredScope::Clients,
                'supplier' => FormRequiredScope::Suppliers,
                'carrier' => FormRequiredScope::Carriers,
                'employee' => FormRequiredScope::Employees,
                'representative' => FormRequiredScope::Representatives,
            ];
            if (isset($byKey[$first])) {
                return $byKey[$first];
            }
        }

        return FormRequiredScope::Generic;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function storedValues(EntityType $entity, FormRequiredScope $scope): array
    {
        $rows = FormFieldDefault::query()
            ->where('entity_type', $entity)
            ->where('scope', $scope->value)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $raw = $row->value['v'] ?? null;
            $out[$row->field_key][$row->audience] = $this->normalizeStoredValue(
                $row->field_key,
                $raw,
                $scope,
            );
        }

        return $out;
    }

    /**
     * @param  list<string>  $fieldKeys
     * @return array<string, mixed>
     */
    private function resolveAudiencePayload(
        FormRequiredScope $scope,
        string $audience,
        array $stored,
        array $fieldKeys,
    ): array {
        $payload = [];

        foreach ($fieldKeys as $key) {
            if ($key === 'type') {
                continue;
            }

            $value = $stored[$key][$audience] ?? null;
            if ($value === null && $key !== 'type') {
                continue;
            }

            $normalized = $this->normalizeStoredValue($key, $value, $scope);
            if ($normalized === null) {
                continue;
            }

            if ($this->fieldUsesLookup($key) && ! $this->lookups->isValidLookupValue($this->lookupKeyFor($key), $normalized)) {
                continue;
            }

            $payload[$key] = $normalized;
        }

        return $payload;
    }

    private function systemDefaultType(FormRequiredScope $scope): string
    {
        if ($scope === FormRequiredScope::Generic) {
            return PartnerType::Pj->value;
        }

        return PartnerRoleFieldSchema::for(PartnerRoleKind::from($scope->value))['defaultType'];
    }

    private function normalizeStoredValue(string $key, mixed $value, FormRequiredScope $scope): mixed
    {
        if ($value === null) {
            return null;
        }

        $fields = collect($this->catalog->fieldsFor(EntityType::Partner, $scope))->keyBy('key');
        $field = $fields->get($key);
        if ($field === null) {
            return null;
        }

        return match ($field['input']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'decimal' => is_numeric($value) ? (string) $value : null,
            'lookup' => $value === '' ? null : (string) $value,
            default => $value === '' ? null : $value,
        };
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function normalizeIncomingValue(string $key, mixed $value, array $field): mixed
    {
        return match ($field['input']) {
            'boolean' => match ($value) {
                true, 'true', '1', 1 => true,
                false, 'false', '0', 0 => false,
                default => null,
            },
            'decimal' => is_numeric($value) ? (string) $value : null,
            'lookup' => $value === null || $value === '' ? null : (string) $value,
            'text' => is_string($value) ? $value : (is_scalar($value) ? (string) $value : null),
            'enum' => $value === null || $value === '' ? null : (string) $value,
            default => null,
        };
    }

    private function fieldUsesLookup(string $key): bool
    {
        return in_array($key, [
            'status', 'partner_origin_id', 'partner_classification_id', 'commercial_responsible_id',
        ], true);
    }

    private function lookupKeyFor(string $key): string
    {
        return match ($key) {
            'status' => 'partner_status',
            'partner_origin_id' => 'partner_origins',
            'partner_classification_id' => 'partner_classifications',
            'commercial_responsible_id' => 'commercial_responsibles',
            default => '',
        };
    }
}
