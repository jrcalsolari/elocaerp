<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class FinancialTitleStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::FinancialTitle;
    }

    public function group(): string
    {
        return self::GROUP_FINANCIAL;
    }

    protected function table(): string
    {
        return 'financial_titles';
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('open', 'Em aberto', Cat::Todo, [Cap::CountsAsOpenBalance], initial: true, color: 'indigo', description: 'Título pendente de baixa.'),
            BaseState::make('partial', 'Parcial', Cat::InProgress, [Cap::CountsAsOpenBalance], color: 'amber', description: 'Baixado em parte; saldo restante em aberto.'),
            BaseState::make('paid', 'Confirmado', Cat::Done, [Cap::SettlesFinancial], color: 'green', description: 'Lançamento quitado (confirmado).'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal, Cap::HiddenFromDefaultListing], [], color: 'red'),
        ];
    }
}
