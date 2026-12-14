<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class StockReturnStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::StockReturn;
    }

    public function group(): string
    {
        return self::GROUP_OPERATION;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('scheduled', 'Agendado', Cat::Todo, initial: true, color: 'blue'),
            BaseState::make('pending', 'Pendente', Cat::Todo, color: 'amber'),
            BaseState::make('received', 'Recebido', Cat::InProgress, color: 'green'),
            BaseState::make('in_inspection', 'Em vistoria', Cat::InProgress, color: 'indigo'),
            BaseState::make('completed', 'Concluído', Cat::Done, color: 'green'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
        ];
    }
}
