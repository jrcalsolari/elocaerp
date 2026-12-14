<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class InboundWebhookStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::InboundWebhook;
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
        return 'inbound_webhooks';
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
            BaseState::make('active', 'Ativo', Cat::InProgress, initial: true, color: 'green'),
            BaseState::make('paused', 'Pausado', Cat::Todo, color: 'gray'),
        ];
    }
}
