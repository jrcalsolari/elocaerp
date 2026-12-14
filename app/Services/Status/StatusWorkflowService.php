<?php

namespace App\Services\Status;

use App\Enums\EntityType;
use App\Events\Realtime\RecordStatusChanged;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Models\User;
use App\Services\Cancellation\EntityCancellationService;
use App\Support\Status\BaseState;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Motor de situações: a única porta para um usuário (tela, API, copiloto, automação) mudar
 * a situação de um registro.
 *
 * Valida, nesta ordem: transição configurada no workflow → regra do estado base (motor) →
 * permissão → condição TQL → campos obrigatórios → comentário. Depois executa a troca
 * (handler do módulo quando a base muda; só a situação quando a base é a mesma) numa
 * transação com trava do registro, e registra histórico, auditoria e evento em tempo real.
 */
class StatusWorkflowService
{
    public function __construct(
        private readonly StatusModuleRegistry $modules,
        private readonly StatusCatalogRepository $catalog,
        private readonly StatusBehaviorResolver $resolver,
        private readonly StatusTransitionContext $context,
        private readonly TransitionConditionEvaluator $conditions,
    ) {}

    /**
     * Ações disponíveis para o registro, já filtradas por workflow, motor, permissão e condição.
     *
     * @return list<array{id: string|null, label: string, to: array{id: string, key: string, label: string, color: string|null, icon: string|null, base: string, category: string|null}, requires_comment: bool, requires_confirmation: bool, required_fields: list<string>, missing_fields: list<string>}>
     */
    public function availableTransitions(Model $record, ?User $user = null): array
    {
        $module = $this->modules->forRecord($record);
        $current = $this->resolver->definitionForRecord($record);

        if ($module === null || $current === null) {
            return [];
        }

        $user ??= auth()->user();
        $options = [];

        foreach ($this->candidateTransitions($module, $current) as [$transition, $target]) {
            if ($this->blockingReason($record, $module, $current, $target, $transition, $user) !== null) {
                continue;
            }

            $options[$target->getKey()] ??= $this->presentOption($record, $target, $transition);
        }

        return array_values($options);
    }

    /**
     * @param  array{comment?: string|null, fields?: array<string, mixed>, transition_id?: string|null}  $payload
     */
    public function transition(Model $record, StatusDefinition|string $to, array $payload = [], ?User $user = null): Model
    {
        $module = $this->modules->forRecord($record)
            ?? throw ValidationException::withMessages(['status' => 'Este registro não tem situação configurável.']);
        $user ??= auth()->user();

        return DB::transaction(function () use ($record, $to, $payload, $user, $module) {
            $locked = $record->newQueryWithoutScopes()->lockForUpdate()->findOrFail($record->getKey());
            $current = $this->resolver->definitionForRecord($locked);
            $target = $this->resolveTarget($module, $to);

            if ($current !== null && $current->is($target)) {
                return $locked;
            }

            $transition = $this->matchTransition($module, $current, $target, $payload['transition_id'] ?? null);
            $comment = trim((string) ($payload['comment'] ?? '')) ?: null;

            $this->fillRequiredFields($locked, $transition, $payload['fields'] ?? []);

            $reason = $this->blockingReason($locked, $module, $current, $target, $transition, $user, checkWorkflow: false);

            if ($reason !== null) {
                throw ValidationException::withMessages(['status' => $reason]);
            }

            if ($comment === null && $this->requiresComment($transition, $target, $locked)) {
                throw ValidationException::withMessages(['comment' => 'Informe um comentário para esta mudança de situação.']);
            }

            $fromBase = $current?->baseKey() ?? (string) $this->statusKeyOf($locked);
            $toBase = $target->baseKey();

            $updated = $this->context->within(
                $comment,
                $transition?->getKey(),
                $user?->getKey() !== null ? (string) $user->getKey() : null,
                function () use ($locked, $module, $fromBase, $toBase, $target) {
                    if ($fromBase !== $toBase) {
                        $result = app($module->baseHandler())->changeBase($locked, $toBase);
                        $result = $result->fresh() ?? $result;
                    } else {
                        $result = $locked;
                    }

                    if ($result->getAttribute('status_definition_id') !== $target->getKey()) {
                        $result->forceFill(['status_definition_id' => $target->getKey()])->save();
                    }

                    return $result;
                },
                $target->getKey(),
            );

            $this->audit($updated, $current, $target, $comment, $user);
            $this->broadcast($updated, $module, $current, $target);

            return $updated;
        });
    }

    /**
     * Motivo pelo qual a transição não pode ser executada (null = pode).
     */
    public function blockingReason(
        Model $record,
        StatusModuleDefinition $module,
        ?StatusDefinition $current,
        StatusDefinition $target,
        ?StatusTransition $transition,
        ?User $user,
        bool $checkWorkflow = true,
    ): ?string {
        if (! $target->is_active) {
            return "A situação \"{$target->label}\" está inativa.";
        }

        $fromBase = $current?->baseKey() ?? (string) $this->statusKeyOf($record);
        $toBase = $target->baseKey();
        $toState = $module->baseState($toBase);

        if ($toState === null) {
            return "A situação \"{$target->label}\" não está ligada a um estado do sistema.";
        }

        if ($fromBase !== $toBase) {
            if (! $module->allowsBaseTransition($fromBase, $toBase)) {
                return "O sistema não permite ir de \"{$this->baseLabel($module, $fromBase)}\" para \"{$toState->label}\".";
            }

            if ($toState->isSystemOnly()) {
                return "\"{$toState->label}\" é definida pelo sistema (pela ação própria da tela).";
            }
        } elseif ($module->baseState($fromBase)?->isTerminal()) {
            return 'O registro está numa situação final.';
        }

        if ($checkWorkflow && $this->workflowRestricts($module) && $transition === null) {
            return 'Esta mudança não está prevista no fluxo configurado.';
        }

        if ($transition?->required_permission && ($user === null || ! $user->can($transition->required_permission))) {
            return 'Você não tem permissão para esta mudança de situação.';
        }

        if ($transition !== null && ! $this->conditions->matches($record, $module->entityType(), $transition->condition_tql)) {
            return 'A condição desta mudança de situação não é atendida pelo registro.';
        }

        $missing = $this->missingFields($record, $transition);

        if ($checkWorkflow === false && $missing !== []) {
            return 'Preencha antes: '.implode(', ', $missing).'.';
        }

        return null;
    }

    /**
     * @return list<array{0: StatusTransition|null, 1: StatusDefinition}>
     */
    private function candidateTransitions(StatusModuleDefinition $module, StatusDefinition $current): array
    {
        if (! $this->workflowRestricts($module)) {
            return $this->catalog->forEntity($module->entityType())
                ->reject(fn (StatusDefinition $definition) => $definition->is($current))
                ->map(fn (StatusDefinition $definition) => [null, $definition])
                ->values()
                ->all();
        }

        return $this->catalog->transitionsFor($module->entityType())
            ->filter(fn (StatusTransition $transition) => $transition->from_status_definition_id === null
                || $transition->from_status_definition_id === $current->getKey())
            ->map(fn (StatusTransition $transition) => [$transition, $this->catalog->findById($transition->to_status_definition_id)])
            ->filter(fn (array $pair) => $pair[1] !== null && ! $pair[1]->is($current))
            ->values()
            ->all();
    }

    private function matchTransition(StatusModuleDefinition $module, ?StatusDefinition $current, StatusDefinition $target, ?string $transitionId): ?StatusTransition
    {
        $candidates = $this->catalog->transitionsFor($module->entityType())
            ->filter(fn (StatusTransition $transition) => $transition->to_status_definition_id === $target->getKey()
                && ($transition->from_status_definition_id === null || $transition->from_status_definition_id === $current?->getKey()));

        if ($transitionId !== null) {
            $candidates = $candidates->filter(fn (StatusTransition $transition) => $transition->getKey() === $transitionId);
        }

        $match = $candidates->sortBy(fn (StatusTransition $transition) => $transition->from_status_definition_id === null ? 1 : 0)->first();

        if ($match === null && $this->workflowRestricts($module)) {
            throw ValidationException::withMessages([
                'status' => "Esta mudança para \"{$target->label}\" não está prevista no fluxo configurado.",
            ]);
        }

        return $match;
    }

    /**
     * Módulos com workflow configurado só aceitam as transições cadastradas.
     */
    private function workflowRestricts(StatusModuleDefinition $module): bool
    {
        return $module->workflowEditable()
            && $this->catalog->transitionsFor($module->entityType(), activeOnly: false)->isNotEmpty();
    }

    private function resolveTarget(StatusModuleDefinition $module, StatusDefinition|string $to): StatusDefinition
    {
        if ($to instanceof StatusDefinition) {
            $target = $this->catalog->findById($to->getKey()) ?? $to;
        } else {
            $target = $this->catalog->findById($to)
                ?? $this->catalog->find($module->entityType(), $to, activeOnly: false)
                ?? $this->catalog->baseDefault($module->entityType(), $to);
        }

        if ($target === null || $target->entityTypeValue() !== $module->entityType()->value) {
            throw ValidationException::withMessages(['status' => 'Situação de destino inválida para este módulo.']);
        }

        return $target;
    }

    /**
     * QA2-COM-055 (RN-AUD-05): cancelar documento com efeito pelo seletor pede o comentário, que vira o motivo do
     * cancelamento (venda, compra, O.S., locação…).
     */
    private function requiresComment(?StatusTransition $transition, StatusDefinition $target, ?Model $record = null): bool
    {
        return (bool) $transition?->requires_comment
            || (bool) $target->behaviorValue('requires_comment')
            || ($record !== null
                && $target->baseKey() === 'cancelled'
                && app(EntityCancellationService::class)->requiresReason($record));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function fillRequiredFields(Model $record, ?StatusTransition $transition, array $values): void
    {
        $required = $transition?->required_fields ?? [];
        $fill = array_intersect_key($values, array_flip($required));

        if ($fill === []) {
            return;
        }

        $record->forceFill($fill)->save();
    }

    /**
     * @return list<string>
     */
    private function missingFields(Model $record, ?StatusTransition $transition): array
    {
        $labels = [];

        foreach ($transition?->required_fields ?? [] as $field) {
            $value = $record->getAttribute($field);

            if ($value === null || $value === '' || $value === []) {
                $labels[] = $field;
            }
        }

        return $labels;
    }

    /**
     * @return array{id: string|null, label: string, to: array{id: string, key: string, label: string, color: string|null, icon: string|null, base: string, category: string|null}, requires_comment: bool, requires_confirmation: bool, required_fields: list<string>, missing_fields: list<string>}
     */
    private function presentOption(Model $record, StatusDefinition $target, ?StatusTransition $transition): array
    {
        return [
            'id' => $transition?->getKey(),
            'label' => $transition !== null && filled($transition->label) ? (string) $transition->label : (string) $target->label,
            'to' => [
                'id' => $target->getKey(),
                'key' => $target->key,
                'label' => (string) $target->label,
                'color' => $target->color,
                'icon' => $target->icon,
                'base' => $target->baseKey(),
                'category' => $target->resolvedCategory()?->value,
            ],
            'requires_comment' => $this->requiresComment($transition, $target, $record),
            'requires_confirmation' => (bool) $transition?->requires_confirmation,
            'required_fields' => array_values($transition?->required_fields ?? []),
            'missing_fields' => $this->missingFields($record, $transition),
        ];
    }

    private function audit(Model $record, ?StatusDefinition $from, StatusDefinition $to, ?string $comment, ?User $user): void
    {
        try {
            activity()
                ->performedOn($record)
                ->causedBy($user)
                ->withProperties([
                    'from' => $from?->key,
                    'from_label' => $from?->label,
                    'to' => $to->key,
                    'to_label' => $to->label,
                    'comment' => $comment,
                ])
                ->log('Situação alterada');
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function broadcast(Model $record, StatusModuleDefinition $module, ?StatusDefinition $from, StatusDefinition $to): void
    {
        $tenantId = tenant('id');

        if ($tenantId === null) {
            return;
        }

        $payload = [
            'entity_type' => $module->entityType()->value,
            'record_id' => $record->getKey(),
            'from' => $from?->getKey(),
            'to' => $to->getKey(),
            'to_label' => $to->label,
            'base' => $to->baseKey(),
            'category' => $to->resolvedCategory()?->value,
        ];

        DB::afterCommit(fn () => rescue(fn () => event(new RecordStatusChanged((string) $tenantId, $payload)), report: false));
    }

    private function baseLabel(StatusModuleDefinition $module, string $key): string
    {
        return $module->baseState($key)?->label ?? $key;
    }

    private function statusKeyOf(Model $record): ?string
    {
        $status = $record->getAttribute('status');

        return $status instanceof \BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }

    /**
     * Chave do módulo, útil para quem só tem o registro.
     */
    public function entityTypeFor(Model $record): ?EntityType
    {
        return $this->modules->entityTypeForRecord($record);
    }

    /**
     * Estado base atual do registro.
     */
    public function currentBase(Model $record): ?BaseState
    {
        return $this->modules->forRecord($record)?->baseState((string) $this->statusKeyOf($record));
    }
}
