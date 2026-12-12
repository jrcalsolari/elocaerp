<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundWebhookDeliveryStatus;
use App\Models\InboundWebhookDelivery;
use App\Services\Automation\AgentTriggerService;
use Throwable;

/**
 * Processa um evento já gravado, registra o resultado no log, avisa a tela ao vivo e dispara os fluxos.
 */
class InboundDeliveryRunner
{
    public function __construct(
        private readonly InboundWebhookProcessor $processor,
        private readonly InboundWebhookBroadcaster $broadcaster,
        private readonly AgentTriggerService $triggers,
    ) {}

    /**
     * @return bool true quando o erro é transitório e vale tentar de novo
     */
    public function run(InboundWebhookDelivery $delivery, bool $finalAttempt = false): bool
    {
        $webhook = $delivery->webhook;

        if ($webhook === null || $webhook->trashed()) {
            $this->finish($delivery, new InboundProcessOutcome(InboundWebhookDeliveryStatus::Failed, 'Webhook excluído.'), 0);

            return false;
        }

        $delivery->forceFill([
            'status' => InboundWebhookDeliveryStatus::Processing,
            'attempts' => $delivery->attempts + 1,
        ])->save();
        $this->broadcaster->deliveryUpdated($delivery);

        $startedAt = hrtime(true);

        try {
            $outcome = $this->processor->process($webhook, (array) $delivery->payload, $delivery->id);
        } catch (Throwable $exception) {
            report($exception);

            $outcome = new InboundProcessOutcome(
                InboundWebhookDeliveryStatus::Failed,
                $finalAttempt
                    ? 'Erro inesperado ao gravar: '.$exception->getMessage()
                    : 'Erro temporário ao gravar; nova tentativa agendada.',
                retryable: ! $finalAttempt,
            );
        }

        $this->finish($delivery, $outcome, (int) ((hrtime(true) - $startedAt) / 1_000_000));

        if (! $outcome->retryable && $webhook->trigger_flows && in_array($outcome->status, [InboundWebhookDeliveryStatus::Succeeded, InboundWebhookDeliveryStatus::Failed], true)) {
            $this->triggers->inboundWebhookOutcome(
                (string) $webhook->id,
                $outcome->status === InboundWebhookDeliveryStatus::Succeeded ? 'processed' : 'failed',
                $outcome->subject,
                [
                    'webhook_id' => $webhook->id,
                    'webhook_name' => $webhook->name,
                    'delivery_id' => $delivery->id,
                    'external_id' => $delivery->external_id,
                    'actions' => $outcome->actionsRun(),
                    'status' => $outcome->status->value,
                    'message' => $outcome->message,
                    'records' => $outcome->records,
                    'payload' => $delivery->payload,
                ],
            );
        }

        return $outcome->retryable;
    }

    private function finish(InboundWebhookDelivery $delivery, InboundProcessOutcome $outcome, int $durationMs): void
    {
        $delivery->forceFill([
            'status' => $outcome->retryable ? InboundWebhookDeliveryStatus::Received : $outcome->status,
            'actions_run' => $outcome->actions !== [] ? $outcome->actionsRun() : null,
            'result' => [
                'records' => $outcome->records,
                'preview' => $outcome->preview,
                'actions' => $outcome->actions,
            ],
            'errors' => $outcome->errors !== [] ? $outcome->errors : null,
            'error_message' => $outcome->status === InboundWebhookDeliveryStatus::Succeeded ? null : $outcome->message,
            'duration_ms' => $durationMs,
            'processed_at' => $outcome->retryable ? null : now(),
        ])->save();

        $this->broadcaster->deliveryUpdated($delivery);
    }
}
