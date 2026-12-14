<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class ShipmentStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Shipment;
    }

    public function group(): string
    {
        return self::GROUP_OPERATION;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Rascunho', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('pending', 'Pendente', Cat::Todo, color: 'amber'),
            BaseState::make('scheduled', 'Agendado', Cat::InProgress, color: 'blue'),
            BaseState::make('shipped', 'Enviado', Cat::InProgress, color: 'green'),
            BaseState::make('in_transit', 'Em transporte', Cat::InProgress, color: 'indigo'),
            BaseState::make('delivered', 'Entregue', Cat::Done, color: 'green'),
            BaseState::make('completed', 'Concluído', Cat::Done, color: 'green'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
        ];
    }
}
