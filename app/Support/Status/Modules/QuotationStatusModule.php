<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\CommercialDocumentStatusHandler;

class QuotationStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Quotation;
    }

    public function baseHandler(): string
    {
        return CommercialDocumentStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, [], ['pending', 'approved', 'cancelled'], initial: true, color: 'gray', description: 'Orçamento em elaboração.'),
            BaseState::make('pending', 'Pendente', Cat::Todo, [], ['approved', 'cancelled'], color: 'amber', description: 'Enviado ao cliente, aguardando resposta.'),
            BaseState::make('approved', 'Aprovado', Cat::InProgress, [], ['completed', 'cancelled'], color: 'green', description: 'Aceito pelo cliente; pronto para conversão.'),
            BaseState::make('completed', 'Finalizado', Cat::Done, [], ['cancelled'], color: 'blue', description: 'Convertido em venda/locação.'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red', description: 'Recusado ou cancelado.'),
        ];
    }
}
