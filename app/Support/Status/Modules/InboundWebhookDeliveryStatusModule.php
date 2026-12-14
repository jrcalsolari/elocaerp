<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class InboundWebhookDeliveryStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::InboundWebhookDelivery;
    }

    public function group(): string
    {
        return self::GROUP_INTEGRATIONS;
    }

    public function recordsHistory(): bool
    {
        return false;
    }

    protected function table(): string
    {
        return 'inbound_webhook_deliveries';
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
            BaseState::make('received', 'Recebido', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('processing', 'Processando', Cat::InProgress, color: 'blue'),
            BaseState::make('succeeded', 'Processado', Cat::Done, color: 'green'),
            BaseState::make('filtered', 'Filtrado', Cat::Done, color: 'gray'),
            BaseState::make('locked', 'Bloqueado', Cat::InProgress, color: 'amber'),
            BaseState::make('failed', 'Falhou', Cat::Cancelled, color: 'red'),
            BaseState::make('rejected', 'Rejeitado', Cat::Cancelled, color: 'red'),
            BaseState::make('captured', 'Capturado', Cat::Done, color: 'indigo'),
        ];
    }
}
