<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class FieldExpenseStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::FieldExpense;
    }

    public function group(): string
    {
        return self::GROUP_FIELD;
    }

    protected function table(): string
    {
        return 'field_expenses';
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Rascunho', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('submitted', 'Enviada', Cat::InProgress, color: 'blue'),
            BaseState::make('approved', 'Aprovada', Cat::Done, color: 'green'),
            BaseState::make('rejected', 'Rejeitada', Cat::Cancelled, color: 'red'),
        ];
    }
}
