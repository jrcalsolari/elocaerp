<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\CommercialDocumentStatusHandler;

/**
 * Venda (e devolução de venda). Transições espelham CommercialDocumentStatusService.
 */
class SaleStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Sale;
    }

    public function baseHandler(): string
    {
        return CommercialDocumentStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, [], ['pending', 'approved', 'cancelled'], initial: true, color: 'gray', description: 'Pedido em digitação; pode ser alterado livremente.'),
            BaseState::make('pending', 'Pendente', Cat::Todo, [], ['approved', 'cancelled'], color: 'amber', description: 'Aguardando aprovação.'),
            BaseState::make('approved', 'Aprovada', Cat::InProgress, [Cap::MovesStock, Cap::PostsFinancial, Cap::AllowsBilling], ['completed', 'cancelled'], color: 'green', description: 'Movimenta estoque, gera o financeiro e libera o faturamento.'),
            BaseState::make('completed', 'Finalizada', Cat::Done, [], ['cancelled'], color: 'blue', description: 'Pedido concluído (faturado/entregue).'),
            BaseState::make('cancelled', 'Cancelada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red', description: 'Pedido cancelado; efeitos estornados.'),
        ];
    }
}
