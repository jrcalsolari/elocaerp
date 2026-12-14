<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\PurchaseStatusHandler;

class PurchaseStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Purchase;
    }

    public function baseHandler(): string
    {
        return PurchaseStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, [], ['pending', 'approved'], initial: true, color: 'gray'),
            BaseState::make('pending', 'Em andamento', Cat::InProgress, [], ['approved'], color: 'amber'),
            BaseState::make('approved', 'Confirmada', Cat::Done, [Cap::MovesStock, Cap::PostsFinancial], ['cancelled'], color: 'green', description: 'Dá entrada no estoque e gera as contas a pagar.'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
