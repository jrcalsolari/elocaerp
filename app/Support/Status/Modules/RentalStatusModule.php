<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\RentalStatusHandler;

/**
 * Locação (contrato = commercial_documents.type=rental). Fonte única das transições
 * que antes ficavam em RentalStateMachine::TRANSITIONS.
 */
class RentalStatusModule extends CommercialDocumentBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Rental;
    }

    public function baseHandler(): string
    {
        return RentalStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        $ship = Cap::AllowsShipment;
        $link = Cap::AllowsServiceOrderLink;

        return [
            BaseState::make('draft', 'Em aberto', Cat::Todo, [], ['negotiation', 'pending', 'approved', 'cancelled'], initial: true, color: 'gray', description: 'Contrato em elaboração.'),
            BaseState::make('negotiation', 'Em negociação', Cat::Todo, [], ['pending', 'approved', 'cancelled'], color: 'gray'),
            BaseState::make('pending', 'Aguardando aprovação', Cat::Todo, [], ['approved', 'cancelled'], color: 'amber'),
            BaseState::make('approved', 'Aprovada', Cat::InProgress, [$ship, $link], ['draft', 'pending_signature', 'partially_shipped', 'active', 'cancelled'], color: 'blue', description: 'Aprovada; já pode enviar equipamentos.'),
            BaseState::make('pending_signature', 'Aguardando assinatura', Cat::InProgress, [$ship, $link], ['signed', 'partially_shipped', 'active', 'cancelled'], color: 'amber'),
            BaseState::make('signed', 'Assinada', Cat::InProgress, [$ship, $link], ['reserved', 'partially_shipped', 'active', 'cancelled'], color: 'blue'),
            BaseState::make('reserved', 'Reservada', Cat::InProgress, [$ship, $link], ['in_preparation', 'partially_shipped', 'active', 'cancelled'], color: 'indigo'),
            BaseState::make('in_preparation', 'Em preparação', Cat::InProgress, [$ship, $link], ['partially_shipped', 'active', 'cancelled'], color: 'indigo'),
            BaseState::make('partially_shipped', 'Parcialmente enviada', Cat::InProgress, [$ship, $link, Cap::SystemOnly], ['active', 'partially_returned', 'cancelled'], color: 'indigo', description: 'Definida pelo registro de envio.'),
            BaseState::make('active', 'Ativo', Cat::InProgress, [$ship, $link, Cap::MovesStock, Cap::PostsFinancial, Cap::AllowsReturn, Cap::SystemOnly], ['partially_returned', 'renewing', 'completed', 'cancelled'], color: 'green', description: 'Equipamentos com o cliente; gera cobrança.'),
            BaseState::make('partially_returned', 'Parcialmente retornada', Cat::InProgress, [$link, Cap::AllowsReturn, Cap::SystemOnly], ['completed', 'cancelled'], color: 'green', description: 'Definida pelo registro de retorno.'),
            // QA2-COM-072: só a ação Renovar (nova data de fim) prorroga; a situação não é mais escolhida à mão.
            BaseState::make('renewing', 'Em renovação', Cat::InProgress, [$ship, $link, Cap::AllowsReturn, Cap::SystemOnly], ['active', 'partially_returned', 'cancelled'], color: 'blue', description: 'Legado: a ação Renovar devolve a locação a Ativo.'),
            BaseState::make('completed', 'Finalizado', Cat::Done, [Cap::LocksEditing, Cap::Terminal], [], color: 'blue', description: 'Contrato encerrado.'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal, Cap::SystemOnly], [], color: 'red', description: 'Definida pela ação Cancelar (estorna os efeitos).'),
            BaseState::make('reversed', 'Estornada', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal, Cap::SystemOnly, Cap::HiddenFromDefaultListing], [], color: 'red'),
        ];
    }
}
