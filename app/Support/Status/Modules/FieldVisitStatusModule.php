<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\FieldVisitStatusHandler;

class FieldVisitStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::FieldVisit;
    }

    public function group(): string
    {
        return self::GROUP_FIELD;
    }

    protected function table(): string
    {
        return 'field_visits';
    }

    public function baseHandler(): string
    {
        return FieldVisitStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('pending', 'Pendente', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('scheduled', 'Agendada', Cat::Todo, color: 'blue'),
            BaseState::make('en_route', 'Em deslocamento', Cat::InProgress, color: 'gray'),
            BaseState::make('in_progress', 'Em andamento', Cat::InProgress, color: 'amber'),
            BaseState::make('paused', 'Pausada', Cat::InProgress, color: 'amber'),
            BaseState::make('completed', 'Concluída', Cat::Done, [Cap::LocksEditing, Cap::Terminal], [], color: 'green'),
            BaseState::make('impeded', 'Impedida', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'purple'),
        ];
    }
}
