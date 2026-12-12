<?php

namespace App\Services\Integrations\Inbound;

use App\Events\Realtime\InboundWebhookDeliveryUpdated;
use App\Models\InboundWebhookDelivery;

/**
 * Publica no Soketi cada mudança de evento recebido (canal tenant.{id}.inbound-webhooks[.{webhookId}]).
 */
class InboundWebhookBroadcaster
{
    public function __construct(
        private readonly InboundWebhookPresenter $presenter,
    ) {}

    public function deliveryUpdated(InboundWebhookDelivery $delivery, bool $sampleCaptured = false): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $payload = $this->presenter->deliverySummary($delivery);
        $payload['sample_captured'] = $sampleCaptured;

        if ($sampleCaptured) {
            $payload['sample_payload'] = $delivery->payload;
        }

        InboundWebhookDeliveryUpdated::dispatch((string) tenant('id'), (string) $delivery->inbound_webhook_id, $payload);
    }
}
