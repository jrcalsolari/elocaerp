<?php

namespace App\Services\Status;

use App\Events\Realtime\StatusCatalogUpdated;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/**
 * Editor do workflow de um módulo (aba Fluxo): monta a matriz situação × situação com o que o motor
 * suporta e grava as transições configuradas pelo tenant.
 */
class StatusWorkflowEditor
{
    /** Colunas que nunca são "campo obrigatório" de transição. */
    private const NON_FILLABLE_COLUMNS = ['id', 'uuid', 'status', 'status_definition_id', 'type', 'created_at', 'updated_at', 'deleted_at'];

    public function __construct(
        private readonly StatusModuleRegistry $registry,
        private readonly StatusWorkflowProvisioner $provisioner,
        private readonly TransitionConditionEvaluator $conditions,
    ) {}

    /**
     * @return array{entity_type: string, editable: bool, situations: list<array<string, mixed>>, transitions: list<array<string, mixed>>, unsupported: array<string, string>, field_options: list<array{value: string, label: string}>, permission_options: list<array{value: string, label: string}>}|null
     */
    public function workflow(string $entityType): ?array
    {
        $module = $this->registry->find($entityType);

        if ($module === null || $module->isLegacy()) {
            return null;
        }

        $situations = $this->situations($module);
        $unsupported = [];

        foreach ($situations as $from) {
            foreach ($situations as $to) {
                $reason = $this->provisioner->unsupportedReason($module, $from, $to);

                if ($reason !== null) {
                    $unsupported[$from->getKey().'>'.$to->getKey()] = $reason;
                }
            }
        }

        return [
            'entity_type' => $module->entityType()->value,
            'editable' => $module->workflowEditable(),
            'situations' => $situations->map(fn (StatusDefinition $definition) => [
                'id' => $definition->getKey(),
                'key' => $definition->key,
                'label' => $definition->label,
                'color' => $definition->color,
                'icon' => $definition->icon,
                'base' => $definition->baseKey(),
                'category' => $definition->resolvedCategory()?->value,
                'is_active' => (bool) $definition->is_active,
            ])->values()->all(),
            'transitions' => StatusTransition::query()
                ->where('entity_type', $module->entityType()->value)
                ->orderBy('sort_order')
                ->get()
                ->map(fn (StatusTransition $transition) => [
                    'id' => $transition->getKey(),
                    'from_id' => $transition->from_status_definition_id,
                    'to_id' => $transition->to_status_definition_id,
                    'label' => $transition->label,
                    'required_permission' => $transition->required_permission,
                    'required_fields' => array_values($transition->required_fields ?? []),
                    'condition_tql' => $transition->condition_tql,
                    'requires_comment' => (bool) $transition->requires_comment,
                    'requires_confirmation' => (bool) $transition->requires_confirmation,
                    'is_active' => (bool) $transition->is_active,
                    'is_system' => (bool) $transition->is_system,
                ])
                ->values()
                ->all(),
            'unsupported' => $unsupported,
            'field_options' => $this->fieldOptions($module),
            'permission_options' => Permission::query()->orderBy('name')->pluck('name')
                ->map(fn (string $name) => ['value' => $name, 'label' => $name])
                ->values()
                ->all(),
        ];
    }

    /**
     * Grava o fluxo do módulo. Arestas ausentes da lista ficam inativas (nunca apagadas): apagar todas
     * deixaria o módulo "livre", o oposto do que o usuário quis ao desmarcar.
     *
     * @param  list<array<string, mixed>>  $transitions
     */
    public function sync(string $entityType, array $transitions): void
    {
        $module = $this->registry->find($entityType);

        if ($module === null || ! $module->workflowEditable()) {
            throw ValidationException::withMessages(['entity_type' => 'O fluxo deste módulo é definido pelo sistema.']);
        }

        $situations = $this->situations($module)->keyBy(fn (StatusDefinition $definition) => (string) $definition->getKey());
        $fieldKeys = array_column($this->fieldOptions($module), 'value');
        $permissions = Permission::query()->pluck('name')->all();
        $sample = $this->sampleModel($module);
        $errors = [];
        $rows = [];

        foreach (array_values($transitions) as $index => $item) {
            $from = $situations->get((string) ($item['from_id'] ?? ''));
            $to = $situations->get((string) ($item['to_id'] ?? ''));

            if ($from === null || $to === null) {
                $errors["transitions.{$index}"] = 'Situação de origem ou destino inválida.';

                continue;
            }

            $reason = $this->provisioner->unsupportedReason($module, $from, $to);

            if ($reason !== null) {
                $errors["transitions.{$index}"] = "{$from->label} → {$to->label}: {$reason}";

                continue;
            }

            $permission = $item['required_permission'] ?? null;

            if ($permission !== null && $permission !== '' && ! in_array($permission, $permissions, true)) {
                $errors["transitions.{$index}.required_permission"] = 'Permissão desconhecida.';
            }

            $fields = array_values(array_intersect((array) ($item['required_fields'] ?? []), $fieldKeys));
            $condition = trim((string) ($item['condition_tql'] ?? ''));

            if ($condition !== '' && $sample !== null) {
                $conditionError = $this->conditions->validate($module->entityType(), $condition, $sample);

                if ($conditionError !== null) {
                    $errors["transitions.{$index}.condition_tql"] = "Condição inválida: {$conditionError}";
                }
            }

            $rows[$from->getKey().'>'.$to->getKey()] = [
                'entity_type' => $module->entityType()->value,
                'from_status_definition_id' => $from->getKey(),
                'to_status_definition_id' => $to->getKey(),
                'label' => filled($item['label'] ?? null) ? mb_substr((string) $item['label'], 0, 100) : null,
                'required_permission' => filled($permission) ? $permission : null,
                'required_fields' => $fields === [] ? null : $fields,
                'condition_tql' => $condition === '' ? null : $condition,
                'requires_comment' => (bool) ($item['requires_comment'] ?? false),
                'requires_confirmation' => (bool) ($item['requires_confirmation'] ?? false),
                'is_active' => (bool) ($item['is_active'] ?? true),
                'sort_order' => $index + 1,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($module, $rows) {
            $existing = StatusTransition::query()
                ->where('entity_type', $module->entityType()->value)
                ->whereNotNull('from_status_definition_id')
                ->get()
                ->keyBy(fn (StatusTransition $transition) => $transition->from_status_definition_id.'>'.$transition->to_status_definition_id);

            foreach ($rows as $edge => $attributes) {
                $transition = $existing->get($edge) ?? new StatusTransition;
                $transition->fill($attributes)->save();
            }

            foreach ($existing as $edge => $transition) {
                if (! array_key_exists($edge, $rows) && $transition->is_active) {
                    $transition->update(['is_active' => false]);
                }
            }
        });

        $tenantId = tenant('id');

        if ($tenantId !== null) {
            DB::afterCommit(fn () => rescue(fn () => event(new StatusCatalogUpdated((string) $tenantId, ['entity_type' => $module->entityType()->value])), report: false));
        }
    }

    /**
     * @return Collection<int, StatusDefinition>
     */
    /**
     * @return list<array{value: string, label: string}>
     */
    public function fieldOptionsFor(string $entityType): array
    {
        $module = $this->registry->find($entityType);

        return $module === null ? [] : $this->fieldOptions($module);
    }

    private function situations(StatusModuleDefinition $module): Collection
    {
        return StatusDefinition::query()
            ->where('entity_type', $module->entityType()->value)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();
    }

    /**
     * Campos simples do registro que uma transição pode exigir (o diálogo pede só os que faltam).
     *
     * @return list<array{value: string, label: string}>
     */
    private function fieldOptions(StatusModuleDefinition $module): array
    {
        $table = $module->recordTable();
        $fields = $this->conditions->fieldsFor($module->entityType());

        if ($table === null || $fields === []) {
            return [];
        }

        $columns = Schema::getColumnListing($table);
        $labels = $this->conditions->labelsFor($module->entityType());
        $options = [];

        foreach ($fields as $key => $definition) {
            $column = (string) ($definition['column'] ?? '');

            if ($column === '' || str_contains($column, '.') || ! in_array($column, $columns, true) || in_array($column, self::NON_FILLABLE_COLUMNS, true)) {
                continue;
            }

            $options[$column] = [
                'value' => $column,
                'label' => (string) ($labels[$key] ?? $definition['label'] ?? $column),
            ];
        }

        return array_values($options);
    }

    private function sampleModel(StatusModuleDefinition $module): ?Model
    {
        $class = $this->registry->modelClassFor($module->entityType()->value);

        return $class !== null ? new $class : null;
    }
}
