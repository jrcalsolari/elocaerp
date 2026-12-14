<?php

namespace App\Support\Status;

use App\Enums\StatusCapability;
use App\Support\Status\Handlers\DefaultStatusBaseHandler;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Base dos módulos de situação: comportamentos comuns a todos os módulos + utilitários.
 */
abstract class AbstractStatusModule implements StatusModuleDefinition
{
    public const GROUP_COMMERCIAL = 'Comercial';

    public const GROUP_FINANCIAL = 'Financeiro';

    public const GROUP_OPERATION = 'Operação';

    public const GROUP_FIELD = 'Campo';

    public const GROUP_REGISTRY = 'Cadastros';

    public const GROUP_INTEGRATIONS = 'Integrações';

    /** @var list<BaseState>|null */
    private ?array $resolvedBaseStates = null;

    /** @var list<StatusBehavior>|null */
    private ?array $resolvedBehaviors = null;

    /**
     * @return list<BaseState>
     */
    abstract protected function defineBaseStates(): array;

    /**
     * Comportamentos próprios do módulo (além dos comuns).
     *
     * @return list<StatusBehavior>
     */
    protected function defineBehaviors(): array
    {
        return [];
    }

    public function label(): string
    {
        return $this->entityType()->label();
    }

    public function baseStates(): array
    {
        if ($this->resolvedBaseStates !== null) {
            return $this->resolvedBaseStates;
        }

        $states = [];

        foreach (array_values($this->defineBaseStates()) as $index => $state) {
            $states[] = $state->withSortOrder($index + 1);
        }

        return $this->resolvedBaseStates = $states;
    }

    public function baseState(string $key): ?BaseState
    {
        foreach ($this->baseStates() as $state) {
            if ($state->key === $key) {
                return $state;
            }
        }

        return null;
    }

    public function initialBase(): BaseState
    {
        foreach ($this->baseStates() as $state) {
            if ($state->isInitial) {
                return $state;
            }
        }

        return $this->baseStates()[0] ?? throw new LogicException('Módulo de situação sem estados base: '.static::class);
    }

    public function behaviors(): array
    {
        return $this->resolvedBehaviors ??= [...$this->commonBehaviors(), ...$this->defineBehaviors()];
    }

    public function behavior(string $key): ?StatusBehavior
    {
        foreach ($this->behaviors() as $behavior) {
            if ($behavior->key === $key) {
                return $behavior;
            }
        }

        return null;
    }

    public function workflowEditable(): bool
    {
        return true;
    }

    public function allowsCustomSituations(): bool
    {
        return true;
    }

    public function isLegacy(): bool
    {
        return false;
    }

    public function recordsHistory(): bool
    {
        return true;
    }

    public function allowsBaseTransition(string $fromBase, string $toBase): bool
    {
        if ($fromBase === $toBase) {
            return true;
        }

        $from = $this->baseState($fromBase);

        return $from !== null && $this->baseState($toBase) !== null && $from->allowsTransitionTo($toBase);
    }

    public function baseHandler(): string
    {
        return DefaultStatusBaseHandler::class;
    }

    public function recordTable(): ?string
    {
        return null;
    }

    public function scopeRecords(Builder $query): Builder
    {
        return $query;
    }

    /**
     * Comportamentos que todo módulo oferece.
     *
     * @return list<StatusBehavior>
     */
    protected function commonBehaviors(): array
    {
        return [
            new StatusBehavior(
                key: 'blocks_editing',
                label: 'Não deixar alterar o registro',
                description: 'Enquanto estiver nesta situação, ninguém consegue editar.',
                group: StatusBehavior::GROUP_EDITING,
                lockedBy: StatusCapability::LocksEditing,
                lockedValue: true,
            ),
            new StatusBehavior(
                key: 'requires_comment',
                label: 'Pedir um comentário ao mudar para cá',
                description: 'Quem mover o registro para esta situação explica o motivo.',
                group: StatusBehavior::GROUP_FLOW,
            ),
            new StatusBehavior(
                key: 'notify_roles',
                label: 'Avisar estes perfis quando um registro chegar aqui',
                description: 'Os usuários dos perfis marcados recebem uma notificação.',
                type: StatusBehavior::TYPE_ROLES,
                default: [],
                group: StatusBehavior::GROUP_NOTIFICATIONS,
            ),
            new StatusBehavior(
                key: 'sla_hours',
                label: 'Avisar se ficar parado aqui por mais de (horas)',
                description: 'Deixe vazio para não avisar.',
                type: StatusBehavior::TYPE_INT,
                default: null,
                group: StatusBehavior::GROUP_DEADLINES,
                min: 1,
                max: 8760,
            ),
            new StatusBehavior(
                key: 'show_in_listing',
                label: 'Mostrar na listagem',
                description: 'Desligue para esconder estes registros da listagem (continuam acessíveis pelo filtro).',
                default: true,
                group: StatusBehavior::GROUP_DISPLAY,
                lockedBy: StatusCapability::HiddenFromDefaultListing,
                lockedValue: false,
            ),
            new StatusBehavior(
                key: 'show_in_kanban',
                label: 'Coluna no quadro (kanban)',
                description: 'A situação vira uma coluna no modo quadro da listagem.',
                default: true,
                group: StatusBehavior::GROUP_DISPLAY,
            ),
        ];
    }

    /**
     * Atalho para os módulos guardados em commercial_documents.
     *
     * @param  list<string>  $types
     */
    protected function scopeCommercialTypes(Builder $query, array $types): Builder
    {
        return $query->whereIn('type', $types);
    }
}
