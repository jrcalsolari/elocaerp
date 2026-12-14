<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\ServiceOrderStatusHandler;

class ServiceOrderStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::ServiceOrder;
    }

    public function group(): string
    {
        return self::GROUP_OPERATION;
    }

    public function baseHandler(): string
    {
        return ServiceOrderStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('open', 'Em aberto', Cat::Todo, [], ['in_progress', 'waiting_parts', 'completed', 'cancelled'], initial: true, color: 'amber'),
            BaseState::make('in_progress', 'Em andamento', Cat::InProgress, [], ['waiting_parts', 'completed', 'cancelled'], color: 'blue'),
            BaseState::make('waiting_parts', 'Aguardando peças', Cat::InProgress, [], ['in_progress', 'completed', 'cancelled'], color: 'indigo'),
            BaseState::make('completed', 'Concretizada', Cat::Done, [Cap::MovesStock, Cap::PostsFinancial], ['cancelled'], color: 'green', description: 'Baixa as peças do estoque e gera o financeiro.'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
