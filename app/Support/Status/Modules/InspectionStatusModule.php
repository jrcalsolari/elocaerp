<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class InspectionStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Inspection;
    }

    public function group(): string
    {
        return self::GROUP_OPERATION;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('pending', 'Pendente', Cat::Todo, initial: true, color: 'amber'),
            BaseState::make('in_progress', 'Em andamento', Cat::InProgress, color: 'blue'),
            BaseState::make('approved', 'Aprovada', Cat::Done, color: 'green'),
            BaseState::make('rejected', 'Reprovada', Cat::Done, color: 'red'),
        ];
    }
}
