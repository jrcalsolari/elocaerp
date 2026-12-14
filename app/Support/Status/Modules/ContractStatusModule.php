<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\AbstractStatusModule;
use App\Support\Status\BaseState;

/**
 * Legado: o contrato é a própria locação (commercial_documents.type=rental, módulo Locação).
 * Nenhum registro usa este catálogo; ele fica oculto da configuração.
 */
class ContractStatusModule extends AbstractStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Contract;
    }

    public function group(): string
    {
        return self::GROUP_COMMERCIAL;
    }

    public function isLegacy(): bool
    {
        return true;
    }

    public function workflowEditable(): bool
    {
        return false;
    }

    public function allowsCustomSituations(): bool
    {
        return false;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('active', 'Ativo', Cat::InProgress, color: 'green'),
            BaseState::make('completed', 'Finalizado', Cat::Done, color: 'blue'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
