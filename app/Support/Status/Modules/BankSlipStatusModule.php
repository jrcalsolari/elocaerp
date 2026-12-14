<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class BankSlipStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::BankSlip;
    }

    public function group(): string
    {
        return self::GROUP_FINANCIAL;
    }

    protected function table(): string
    {
        return 'bank_slips';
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
            BaseState::make('draft', 'Rascunho', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('remitted', 'Remessado', Cat::InProgress, color: 'blue'),
            BaseState::make('registered', 'Registrado', Cat::InProgress, color: 'blue'),
            BaseState::make('write_off_pending', 'Pendente baixa no banco', Cat::InProgress, color: 'amber'),
            BaseState::make('rejected', 'Rejeitado', Cat::Cancelled, color: 'red'),
            BaseState::make('paid', 'Pago', Cat::Done, [Cap::SettlesFinancial], color: 'green'),
            BaseState::make('written_off', 'Baixado no banco', Cat::Done, color: 'gray'),
            BaseState::make('protested', 'Protestado', Cat::InProgress, color: 'amber'),
            BaseState::make('negativated', 'Negativado', Cat::InProgress, color: 'red'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::Terminal], [], color: 'gray'),
        ];
    }
}
