<?php

namespace App\Services\Form;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\FormRequiredField;
use App\Support\Form\FormRequiredFieldCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FormRequiredFieldService
{
    public function __construct(
        private readonly FormRequiredFieldCatalog $catalog,
    ) {}

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string, required: bool, configurable: bool}>
     */
    public function catalog(EntityType $entity, FormRequiredScope $scope): array
    {
        $extraKeys = $this->extraKeys($entity, $scope);
        $systemRequired = $this->catalog->systemRequiredKeys($entity, $scope);

        return collect($this->catalog->fieldsFor($entity, $scope))
            ->map(function (array $field) use ($extraKeys, $systemRequired) {
                $required = in_array($field['key'], $systemRequired, true)
                    || in_array($field['key'], $extraKeys, true);

                return [
                    ...$field,
                    'required' => $required,
                    'configurable' => $field['lock'] === 'none',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function extraKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        return FormRequiredField::query()
            ->where('entity_type', $entity)
            ->where('scope', $scope->value)
            ->orderBy('field_key')
            ->pluck('field_key')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function resolvedKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        $catalogKeys = $this->catalogKeys($entity, $scope);

        return collect($this->catalog->systemRequiredKeys($entity, $scope))
            ->merge($this->extraKeys($entity, $scope))
            ->filter(fn (string $key) => in_array($key, $catalogKeys, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Metadados dos campos obrigatórios resolvidos (sistema + tenant) para tours e UI.
     *
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string, required: bool, configurable: bool}>
     */
    public function resolvedMeta(EntityType $entity, FormRequiredScope $scope): array
    {
        $keys = $this->resolvedKeys($entity, $scope);

        return collect($this->catalog($entity, $scope))
            ->filter(fn (array $field) => in_array($field['key'], $keys, true))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $keys
     */
    public function sync(EntityType $entity, FormRequiredScope $scope, array $keys): void
    {
        $allowed = $this->catalog->configurableKeys($entity, $scope);
        $invalid = array_values(array_diff($keys, $allowed));

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'fields' => 'Campos inválidos ou bloqueados: '.implode(', ', $invalid),
            ]);
        }

        DB::transaction(function () use ($entity, $scope, $keys) {
            FormRequiredField::query()
                ->where('entity_type', $entity)
                ->where('scope', $scope->value)
                ->delete();

            foreach (array_values(array_unique($keys)) as $key) {
                FormRequiredField::query()->create([
                    'entity_type' => $entity,
                    'scope' => $scope->value,
                    'field_key' => $key,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public function mergeRequired(array $rules, EntityType $entity, FormRequiredScope $scope): array
    {
        $catalogKeys = $this->catalogKeys($entity, $scope);

        foreach ($this->extraKeys($entity, $scope) as $fieldKey) {
            if (! array_key_exists($fieldKey, $rules)) {
                continue;
            }

            if (! in_array($fieldKey, $catalogKeys, true)) {
                continue;
            }

            $fieldRules = $rules[$fieldKey];
            if (! is_array($fieldRules)) {
                $fieldRules = [$fieldRules];
            }

            if ($this->hasSystemRequiredRule($fieldRules) || $this->isProhibited($fieldRules)) {
                continue;
            }

            $fieldRules = array_values(array_filter(
                $fieldRules,
                fn (mixed $rule) => $rule !== 'nullable',
            ));

            array_unshift($fieldRules, 'required');
            $rules[$fieldKey] = $fieldRules;
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function catalogKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        return collect($this->catalog->fieldsFor($entity, $scope))
            ->pluck('key')
            ->values()
            ->all();
    }

    /**
     * @param  list<mixed>  $fieldRules
     */
    private function hasSystemRequiredRule(array $fieldRules): bool
    {
        foreach ($fieldRules as $rule) {
            if ($rule === 'required') {
                return true;
            }

            if (is_string($rule) && str_starts_with($rule, 'required_')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $fieldRules
     */
    private function isProhibited(array $fieldRules): bool
    {
        foreach ($fieldRules as $rule) {
            if ($rule === 'prohibited') {
                return true;
            }

            if (is_string($rule) && str_starts_with($rule, 'prohibited')) {
                return true;
            }
        }

        return false;
    }
}
