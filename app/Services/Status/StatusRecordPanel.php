<?php

namespace App\Services\Status;

use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Support\Status\StatusModuleRegistry;
use App\Support\Status\StatusPermissionMap;
use Illuminate\Database\Eloquent\Model;

/**
 * Dados do painel de situação de um registro (menu de transição + histórico), servidos a qualquer
 * tela pela prop sob demanda `statusPanel` (ver HandleInertiaRequests).
 */
class StatusRecordPanel
{
    public function __construct(
        private readonly StatusModuleRegistry $registry,
        private readonly StatusWorkflowService $workflow,
        private readonly StatusWorkflowEditor $editor,
        private readonly StatusPermissionMap $permissions,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function build(string $entityType, string $recordId, ?User $user): ?array
    {
        $record = $this->registry->findRecord($entityType, $recordId);

        if ($record === null || $user === null) {
            return null;
        }

        $permission = $this->permissions->updatePermissionFor($record);
        $canUpdate = $permission !== null && $user->can($permission);
        $canView = $canUpdate || ($permission !== null && $user->can(str_replace('.update', '.view', $permission)));

        if (! $canView) {
            return null;
        }

        $fieldLabels = collect($this->editor->fieldOptionsFor($entityType))->pluck('label', 'value')->all();
        $situation = $record->situation();

        return [
            'entity_type' => $entityType,
            'record_id' => (string) $record->getKey(),
            'current' => $situation ? $this->presentSituation($situation) : null,
            'can_transition' => $canUpdate,
            'options' => $canUpdate
                ? array_map(fn (array $option) => [
                    ...$option,
                    'required_fields' => $this->labelFields($option['required_fields'], $fieldLabels),
                    'missing_fields' => $this->labelFields($option['missing_fields'], $fieldLabels),
                ], $this->workflow->availableTransitions($record, $user))
                : [],
            'history' => $this->history($record),
        ];
    }

    /**
     * @return array{id: string, label: string, color: string|null, icon: string|null, description: string|null, base: string, base_label: string|null, category: string|null}
     */
    private function presentSituation(StatusDefinition $situation): array
    {
        return [
            'id' => (string) $situation->getKey(),
            'label' => $situation->label,
            'color' => $situation->color,
            'icon' => $situation->icon,
            'description' => $situation->description,
            'base' => $situation->baseKey(),
            'base_label' => $situation->baseState()?->label,
            'category' => $situation->resolvedCategory()?->value,
        ];
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, string>  $labels
     * @return list<array{key: string, label: string}>
     */
    private function labelFields(array $fields, array $labels): array
    {
        return array_map(fn (string $field) => ['key' => $field, 'label' => $labels[$field] ?? $field], $fields);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(Model $record): array
    {
        $query = DocumentStatusInterval::query()->with('statusDefinition');

        if ($record instanceof CommercialDocument) {
            $query->where('commercial_document_id', $record->getKey());
        } else {
            $query->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey());
        }

        $intervals = $query->latest('entered_at')->limit(50)->get();
        $users = User::query()
            ->whereIn('id', $intervals->pluck('entered_by_user_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        return $intervals->map(fn (DocumentStatusInterval $interval) => [
            'id' => (string) $interval->getKey(),
            'situation' => $interval->statusDefinition
                ? $this->presentSituation($interval->statusDefinition)
                : ['id' => null, 'label' => $interval->status, 'color' => null, 'icon' => null, 'description' => null, 'base' => $interval->status, 'base_label' => null, 'category' => null],
            'entered_at' => $interval->entered_at?->toIso8601String(),
            'exited_at' => $interval->exited_at?->toIso8601String(),
            'duration_seconds' => $interval->exited_at
                ? (int) $interval->duration_seconds
                : (int) $interval->entered_at?->diffInSeconds(now()),
            'is_current' => $interval->exited_at === null,
            'comment' => $interval->comment,
            'user' => $users[$interval->entered_by_user_id] ?? null,
        ])->values()->all();
    }
}
