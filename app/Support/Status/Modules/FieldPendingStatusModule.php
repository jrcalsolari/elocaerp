<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class FieldPendingStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::FieldPending;
    }

    public function group(): string
    {
        return self::GROUP_FIELD;
    }

    protected function table(): string
    {
        return 'field_pendings';
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('open', 'Aberta', Cat::Todo, initial: true, color: 'amber'),
            BaseState::make('in_progress', 'Em tratativa', Cat::InProgress, color: 'blue'),
            BaseState::make('resolved', 'Resolvida', Cat::Done, [Cap::LocksEditing, Cap::Terminal], [], color: 'green'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
        ];
    }
}
