<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Enums\TicketStatus;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\TicketStatusHandler;

class TicketStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Ticket;
    }

    public function group(): string
    {
        return self::GROUP_OPERATION;
    }

    public function baseHandler(): string
    {
        return TicketStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        $to = fn (TicketStatus $status): array => $status->allowedTransitions();

        return [
            BaseState::make('open', 'Aberto', Cat::Todo, [], $to(TicketStatus::Open), initial: true, color: 'blue'),
            BaseState::make('in_progress', 'Em atendimento', Cat::InProgress, [], $to(TicketStatus::InProgress), color: 'indigo'),
            BaseState::make('waiting', 'Aguardando', Cat::InProgress, [], $to(TicketStatus::Waiting), color: 'amber'),
            BaseState::make('resolved', 'Resolvido', Cat::Done, [], $to(TicketStatus::Resolved), color: 'green'),
            BaseState::make('closed', 'Encerrado', Cat::Done, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
