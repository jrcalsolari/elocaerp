<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookStatus;
use App\Jobs\Integrations\ProcessInboundWebhookDeliveryJob;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Regras de cadastro dos webhooks de entrada: segredo e token gerados aqui, rotação com carência,
 * modo captura, simulação (sem gravar) e reprocessamento.
 */
class InboundWebhookService
{
    public function __construct(
        private readonly InboundWebhookProcessor $processor,
        private readonly InboundMappingValidator $mappingValidator,
        private readonly InboundWebhookBroadcaster $broadcaster,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{webhook: InboundWebhook, secret: string}
     */
    public function create(array $data, ?string $userId): array
    {
        $secret = $this->newSecret();

        $webhook = InboundWebhook::query()->create(array_merge($this->normalize($data), [
            'token' => $this->newToken(),
            'signing_secret' => $secret,
            'status' => $data['status'] ?? InboundWebhookStatus::Active->value,
            'created_by' => $userId,
        ]));

        return ['webhook' => $webhook, 'secret' => $secret];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(InboundWebhook $webhook, array $data): InboundWebhook
    {
        $data = $this->normalize($data);

        if (array_key_exists('target_key', $data) && $data['target_key'] !== $webhook->target_key && ! array_key_exists('mapping', $data)) {
            $data['mapping'] = ['fields' => [], 'children' => []];
        }

        $webhook->update($data);

        return $webhook->refresh();
    }

    public function delete(InboundWebhook $webhook): void
    {
        $webhook->delete();
    }

    public function setStatus(InboundWebhook $webhook, InboundWebhookStatus $status): InboundWebhook
    {
        $webhook->update(['status' => $status->value]);

        return $webhook;
    }

    /**
     * Novo segredo; o anterior segue aceito durante a carência para o sistema de origem trocar sem perder eventos.
     */
    public function rotateSecret(InboundWebhook $webhook): string
    {
        $secret = $this->newSecret();

        $webhook->update([
            'previous_signing_secret' => $webhook->signing_secret,
            'previous_secret_expires_at' => now()->addHours((int) config('automation.inbound_webhooks.secret_grace_hours', 24)),
            'signing_secret' => $secret,
        ]);

        return $secret;
    }

    public function rotateToken(InboundWebhook $webhook): InboundWebhook
    {
        $webhook->update(['token' => $this->newToken()]);

        return $webhook;
    }

    public function startListening(InboundWebhook $webhook): InboundWebhook
    {
        $webhook->update([
            'listening_until' => now()->addMinutes((int) config('automation.inbound_webhooks.listen_minutes', 10)),
        ]);

        return $webhook;
    }

    public function stopListening(InboundWebhook $webhook): InboundWebhook
    {
        $webhook->update(['listening_until' => null]);

        return $webhook;
    }

    /**
     * Simula o processamento com um payload de amostra: mapeia, valida e diz se criaria ou atualizaria, sem gravar.
     *
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    public function test(InboundWebhook $webhook, array $payload, bool $saveAsSample = true): array
    {
        if ($saveAsSample) {
            $webhook->update(['sample_payload' => $payload]);
        }

        $outcome = $this->processor->process($webhook, $payload, dryRun: true);

        return array_merge($outcome->toArray(), [
            'webhook_id' => $webhook->id,
            'mapping_issues' => $this->mappingValidator->issues($webhook),
            'tested_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Reprocessa um evento: cria um novo registro de evento (mantém o histórico) e enfileira.
     */
    public function reprocess(InboundWebhookDelivery $delivery): InboundWebhookDelivery
    {
        if ($delivery->payload === null) {
            throw ValidationException::withMessages([
                'delivery' => 'Este evento foi rejeitado na entrada e não tem corpo para reprocessar.',
            ]);
        }

        $replay = InboundWebhookDelivery::query()->create([
            'inbound_webhook_id' => $delivery->inbound_webhook_id,
            'idempotency_key' => 'replay:'.Str::uuid()->toString(),
            'replay_of_id' => $delivery->replay_of_id ?? $delivery->id,
            'source_ip' => $delivery->source_ip,
            'headers' => $delivery->headers,
            'payload' => $delivery->payload,
            'payload_bytes' => $delivery->payload_bytes,
            'signature_valid' => $delivery->signature_valid,
            'external_id' => $delivery->external_id,
            'status' => InboundWebhookDeliveryStatus::Received,
        ]);

        $this->broadcaster->deliveryUpdated($replay);

        ProcessInboundWebhookDeliveryJob::dispatch($replay->id)
            ->onQueue(config('automation.inbound_webhooks.queue'))
            ->afterCommit();

        return $replay;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        if (array_key_exists('ip_allowlist', $data)) {
            $data['ip_allowlist'] = array_values(array_filter(array_map(
                fn ($ip) => trim((string) $ip),
                (array) $data['ip_allowlist'],
            )));
        }

        if (array_key_exists('source_system', $data) && filled($data['source_system'])) {
            $data['source_system'] = Str::slug((string) $data['source_system'], '_');
        }

        foreach (['signature_prefix', 'timestamp_header', 'external_id_path', 'event_id_path', 'description'] as $nullable) {
            if (array_key_exists($nullable, $data) && blank($data[$nullable])) {
                $data[$nullable] = null;
            }
        }

        if (array_key_exists('mapping', $data)) {
            $data['mapping'] = $this->mappingValidator->normalize((array) $data['mapping']);
        }

        if (array_key_exists('routes', $data)) {
            $data['routes'] = $this->mappingValidator->normalizeRoutes((array) $data['routes']);
        }

        if (array_key_exists('filter_rules', $data)) {
            $filter = InboundFilterEvaluator::normalize((array) $data['filter_rules']);
            $data['filter_rules'] = $filter['rules'] === [] ? null : $filter;
        }

        return $data;
    }

    private function newSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    private function newToken(): string
    {
        do {
            $token = Str::random(48);
        } while (InboundWebhook::withTrashed()->where('token', $token)->exists());

        return $token;
    }
}
