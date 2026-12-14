<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class BillingCycleStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::BillingCycle;
    }

    public function group(): string
    {
        return self::GROUP_FINANCIAL;
    }

    public function workflowEditable(): bool
    {
        return false;
    }

    public function allowsCustomSituations(): bool
    {
        return false;
    }

    protected function table(): string
    {
        return 'billing_cycles';
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('pending', 'Pendente', Cat::Todo, initial: true, color: 'amber'),
            BaseState::make('invoiced', 'Faturado', Cat::Done, [Cap::PostsFinancial], color: 'green', description: 'Fatura emitida e financeiro gerado.'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
        ];
    }
}
