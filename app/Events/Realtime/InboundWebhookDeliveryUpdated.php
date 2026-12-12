<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Evento recebido ou com processamento atualizado; alimenta ao vivo a aba de eventos e a captura de amostra.
 */
class InboundWebhookDeliveryUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $delivery
     */
    public function __construct(
        public string $tenantId,
        public string $webhookId,
        public array $delivery,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}.inbound-webhooks"),
            new PrivateChannel("tenant.{$this->tenantId}.inbound-webhooks.{$this->webhookId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'inbound-webhook.delivery.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['delivery' => $this->delivery];
    }
}
