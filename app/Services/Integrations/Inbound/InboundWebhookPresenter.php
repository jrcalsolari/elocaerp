<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookOperationMode;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;

/**
 * Formato dos webhooks de entrada e dos eventos recebidos para a tela e para o realtime.
 * Segredos nunca saem daqui; o rótulo de status é resolvido no front pelo catálogo de status_definitions.
 */
class InboundWebhookPresenter
{
    public function __construct(
        private readonly InboundTargetRegistry $targets,
    ) {}

    /**
     * @param  array{total?: int, failed?: int, succeeded?: int}  $stats
     * @return array<string, mixed>
     */
    public function webhook(InboundWebhook $webhook, array $stats = []): array
    {
        $target = $this->targets->find($webhook->target_key);

        return [
            'id' => $webhook->id,
            'name' => $webhook->name,
            'description' => $webhook->description,
            'source_system' => $webhook->source_system,
            'receive_url' => $webhook->receiveUrl(),
            'secret_hint' => $this->secretHint((string) $webhook->signing_secret),
            'has_previous_secret' => filled($webhook->previous_signing_secret)
                && $webhook->previous_secret_expires_at?->isFuture(),
            'previous_secret_expires_at' => $webhook->previous_secret_expires_at?->toIso8601String(),
            'signature_header' => $webhook->signature_header,
            'signature_algorithm' => $webhook->signature_algorithm?->value,
            'signature_encoding' => $webhook->signature_encoding?->value,
            'signature_prefix' => $webhook->signature_prefix,
            'timestamp_header' => $webhook->timestamp_header,
            'timestamp_tolerance_seconds' => $webhook->timestamp_tolerance_seconds,
            'ip_allowlist' => array_values((array) ($webhook->ip_allowlist ?? [])),
            'target_key' => $webhook->target_key,
            'target_label' => $target?->label() ?? $webhook->target_key,
            'target_icon' => $target?->icon() ?? 'cube',
            'operation_mode' => $webhook->operation_mode?->value ?? InboundWebhookOperationMode::Upsert->value,
            'external_id_path' => $webhook->external_id_path,
            'event_id_path' => $webhook->event_id_path,
            'filter_rules' => InboundFilterEvaluator::normalize($webhook->filter_rules),
            'principal_mode' => $webhook->principal_mode?->value ?? InboundPrincipalRunMode::Always->value,
            'routes' => array_values(array_map(function (array $route): array {
                $routeTarget = $this->targets->find((string) ($route['target_key'] ?? ''));

                return array_merge($route, [
                    'conditions' => InboundFilterEvaluator::normalize((array) ($route['conditions'] ?? [])),
                    'target_label' => $routeTarget?->label() ?? ($route['target_key'] ?? ''),
                    'target_icon' => $routeTarget?->icon() ?? 'cube',
                ]);
            }, array_filter((array) ($webhook->routes ?? []), 'is_array'))),
            'mapping' => $webhook->mapping ?? ['fields' => [], 'children' => []],
            'sample_payload' => $webhook->sample_payload,
            'listening_until' => $webhook->isListening() ? $webhook->listening_until?->toIso8601String() : null,
            'trigger_flows' => (bool) $webhook->trigger_flows,
            'acting_user_id' => $webhook->acting_user_id,
            'status' => $webhook->status,
            'last_received_at' => $webhook->last_received_at?->toIso8601String(),
            'created_at' => $webhook->created_at?->toIso8601String(),
            'stats' => [
                'total' => (int) ($stats['total'] ?? 0),
                'succeeded' => (int) ($stats['succeeded'] ?? 0),
                'failed' => (int) ($stats['failed'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function deliverySummary(InboundWebhookDelivery $delivery): array
    {
        $status = $delivery->status instanceof InboundWebhookDeliveryStatus
            ? $delivery->status
            : InboundWebhookDeliveryStatus::tryFrom((string) $delivery->status);

        return [
            'id' => $delivery->id,
            'inbound_webhook_id' => $delivery->inbound_webhook_id,
            'status' => $status?->value,
            'is_final' => $status?->isFinal() ?? true,
            'is_test' => (bool) $delivery->is_test,
            'replay_of_id' => $delivery->replay_of_id,
            'external_id' => $delivery->external_id,
            'source_ip' => $delivery->source_ip,
            'signature_valid' => (bool) $delivery->signature_valid,
            'payload_bytes' => (int) $delivery->payload_bytes,
            'attempts' => (int) $delivery->attempts,
            'duration_ms' => $delivery->duration_ms,
            'error_message' => $delivery->error_message,
            'actions' => collect((array) ($delivery->result['records'] ?? []))
                ->pluck('action')
                ->countBy()
                ->all(),
            'actions_run' => array_values((array) ($delivery->actions_run ?? [])),
            'created_at' => $delivery->created_at?->toIso8601String(),
            'processed_at' => $delivery->processed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function deliveryDetail(InboundWebhookDelivery $delivery): array
    {
        return array_merge($this->deliverySummary($delivery), [
            'headers' => $delivery->headers ?? [],
            'payload' => $delivery->payload,
            'result' => $delivery->result,
            'errors' => $delivery->errors ?? [],
        ]);
    }

    private function secretHint(string $secret): string
    {
        if ($secret === '') {
            return '';
        }

        return substr($secret, 0, 6).'…'.substr($secret, -4);
    }
}
