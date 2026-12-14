<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\CommercialDocumentStatusHandler;

/**
 * Documentos comerciais sem catálogo próprio: negociação, proposta e reserva operacional.
 */
class CommercialDocumentStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::CommercialDocument;
    }

    public function label(): string
    {
        return 'Negociação, proposta e reserva';
    }

    public function baseHandler(): string
    {
        return CommercialDocumentStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Rascunho', Cat::Todo, [], ['pending', 'approved', 'cancelled'], initial: true, color: 'gray'),
            BaseState::make('pending', 'Pendente', Cat::Todo, [], ['approved', 'cancelled'], color: 'amber'),
            BaseState::make('approved', 'Aprovado', Cat::InProgress, [Cap::MovesStock, Cap::PostsFinancial], ['active', 'completed', 'cancelled'], color: 'green'),
            BaseState::make('active', 'Ativo', Cat::InProgress, [Cap::MovesStock, Cap::PostsFinancial], ['completed', 'cancelled'], color: 'green'),
            BaseState::make('completed', 'Concluído', Cat::Done, [], ['cancelled'], color: 'blue'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
        ];
    }
}
