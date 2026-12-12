<?php

namespace App\Jobs\Integrations;

use App\Models\InboundWebhookDelivery;
use App\Services\Integrations\Inbound\InboundDeliveryRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use RuntimeException;

/**
 * Processa um evento recebido fora da requisição HTTP. O tenant volta pelo QueueTenancyBootstrapper.
 * Erros de dados e bloqueios pela situação terminam na hora; só falhas transitórias são retentadas.
 */
class ProcessInboundWebhookDeliveryJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public string $deliveryId,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    /**
     * Eventos do mesmo registro externo são processados em ordem, um de cada vez.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        $delivery = InboundWebhookDelivery::query()->find($this->deliveryId, ['id', 'inbound_webhook_id', 'external_id']);
        $key = $delivery !== null
            ? $delivery->inbound_webhook_id.':'.($delivery->external_id ?? $delivery->id)
            : $this->deliveryId;

        return [(new WithoutOverlapping('inbound-webhook:'.$key))->releaseAfter(5)->expireAfter(120)];
    }

    public function handle(InboundDeliveryRunner $runner): void
    {
        $delivery = InboundWebhookDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->status->isFinal()) {
            return;
        }

        $retry = $runner->run($delivery, finalAttempt: $this->attempts() >= $this->tries);

        if ($retry) {
            throw new RuntimeException("Falha transitória ao processar o evento {$this->deliveryId}.");
        }
    }
}
