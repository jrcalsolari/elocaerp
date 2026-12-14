<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class PurchaseQuoteStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::PurchaseQuote;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('pending', 'Pendente', Cat::InProgress, color: 'amber', description: 'Aguardando respostas dos fornecedores.'),
            BaseState::make('approved', 'Aprovada', Cat::InProgress, color: 'green'),
            BaseState::make('completed', 'Finalizada', Cat::Done, color: 'blue', description: 'Pedido de compra gerado.'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
