<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundWebhookDeliveryStatus;
use App\Jobs\Integrations\ProcessInboundWebhookDeliveryJob;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Porta de entrada pública: token → situação → IP → tamanho → assinatura → corpo → idempotência.
 *
 * Nunca processa na requisição: grava o evento e despacha o job, respondendo 202 rapidamente.
 */
class InboundWebhookReceiver
{
    /** Headers que nunca são guardados no log. */
    private const REDACTED_HEADERS = ['authorization', 'cookie', 'proxy-authorization', 'x-api-key'];

    public function __construct(
        private readonly SignatureVerifier $signatures,
        private readonly PayloadPathResolver $paths,
        private readonly InboundWebhookBroadcaster $broadcaster,
        private readonly InboundRouteResolver $routes,
    ) {}

    public function receive(string $token, Request $request): InboundReceiveResult
    {
        $webhook = InboundWebhook::query()->where('token', $token)->first();

        if ($webhook === null) {
            return InboundReceiveResult::make(404, 'Webhook não encontrado.');
        }

        $listening = $webhook->isListening();

        if (! $webhook->isActive() && ! $listening) {
            return InboundReceiveResult::make(423, 'Webhook pausado.');
        }

        if (! $this->ipAllowed($webhook, (string) $request->ip())) {
            $this->recordRejection($webhook, $request, 'IP de origem não autorizado.');

            return InboundReceiveResult::make(403, 'Origem não autorizada.');
        }

        $body = $request->getContent();
        $maxBytes = (int) config('automation.inbound_webhooks.max_payload_bytes', 1_048_576);

        if (strlen($body) > $maxBytes) {
            $this->recordRejection($webhook, $request, 'Corpo maior que o limite permitido.');

            return InboundReceiveResult::make(413, 'Corpo maior que o limite permitido.');
        }

        $signature = $this->signatures->verify($webhook, $request);
        if (! $signature['valid']) {
            $this->recordRejection($webhook, $request, (string) $signature['reason']);

            return InboundReceiveResult::make(401, 'Assinatura inválida.');
        }

        $payload = $this->decodePayload($body, $request);
        if ($payload === null) {
            $this->recordRejection($webhook, $request, 'Corpo não é um JSON válido.');

            return InboundReceiveResult::make(400, 'Corpo não é um JSON válido.');
        }

        $webhook->forceFill(['last_received_at' => now()])->saveQuietly();

        if ($listening) {
            return $this->capture($webhook, $request, $payload, $body);
        }

        return $this->accept($webhook, $request, $payload, $body);
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function capture(InboundWebhook $webhook, Request $request, array $payload, string $body): InboundReceiveResult
    {
        $webhook->forceFill([
            'sample_payload' => $payload,
            'listening_until' => null,
        ])->saveQuietly();

        $delivery = InboundWebhookDelivery::query()->create([
            'inbound_webhook_id' => $webhook->id,
            'idempotency_key' => 'capture:'.Str::uuid()->toString(),
            'source_ip' => $request->ip(),
            'headers' => $this->safeHeaders($webhook, $request),
            'payload' => $payload,
            'payload_bytes' => strlen($body),
            'signature_valid' => true,
            'status' => InboundWebhookDeliveryStatus::Captured,
            'processed_at' => now(),
        ]);

        $this->broadcaster->deliveryUpdated($delivery, sampleCaptured: true);

        return InboundReceiveResult::make(202, 'Amostra capturada.', ['delivery_id' => $delivery->id]);
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function accept(InboundWebhook $webhook, Request $request, array $payload, string $body): InboundReceiveResult
    {
        $idempotencyKey = $this->idempotencyKey($webhook, $payload, $body);

        $existing = InboundWebhookDelivery::query()
            ->where('inbound_webhook_id', $webhook->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return InboundReceiveResult::make(200, 'Evento já recebido.', [
                'delivery_id' => $existing->id,
                'duplicate' => true,
            ]);
        }

        try {
            $delivery = InboundWebhookDelivery::query()->create([
                'inbound_webhook_id' => $webhook->id,
                'idempotency_key' => $idempotencyKey,
                'source_ip' => $request->ip(),
                'headers' => $this->safeHeaders($webhook, $request),
                'payload' => $payload,
                'payload_bytes' => strlen($body),
                'signature_valid' => true,
                'external_id' => $this->externalId($webhook, $payload),
                'status' => InboundWebhookDeliveryStatus::Received,
            ]);
        } catch (UniqueConstraintViolationException) {
            $duplicate = InboundWebhookDelivery::query()
                ->where('inbound_webhook_id', $webhook->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            return InboundReceiveResult::make(200, 'Evento já recebido.', [
                'delivery_id' => $duplicate?->id,
                'duplicate' => true,
            ]);
        }

        $this->broadcaster->deliveryUpdated($delivery);

        ProcessInboundWebhookDeliveryJob::dispatch($delivery->id)
            ->onQueue(config('automation.inbound_webhooks.queue'))
            ->afterCommit();

        return InboundReceiveResult::make(202, 'Evento recebido.', ['delivery_id' => $delivery->id]);
    }

    /**
     * @return array<mixed>|null
     */
    private function decodePayload(string $body, Request $request): ?array
    {
        if (trim($body) !== '') {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $form = $request->request->all();

        return $form !== [] ? $form : null;
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function idempotencyKey(InboundWebhook $webhook, array $payload, string $body): string
    {
        if (filled($webhook->event_id_path)) {
            $eventId = $this->paths->get($payload, $webhook->event_id_path);

            if (is_scalar($eventId) && (string) $eventId !== '') {
                return 'event:'.Str::limit((string) $eventId, 180, '');
            }
        }

        return 'sha256:'.hash('sha256', $body);
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function externalId(InboundWebhook $webhook, array $payload): ?string
    {
        $path = ($this->routes->plan($webhook, $payload)[0] ?? null)?->externalIdPath;
        if ($path === null) {
            return null;
        }

        $value = $this->paths->get($payload, $path);

        return is_scalar($value) && (string) $value !== '' ? Str::limit((string) $value, 190, '') : null;
    }

    private function ipAllowed(InboundWebhook $webhook, string $ip): bool
    {
        $allowlist = array_values(array_filter((array) ($webhook->ip_allowlist ?? []), 'filled'));

        return $allowlist === [] || IpUtils::checkIp($ip, $allowlist);
    }

    private function recordRejection(InboundWebhook $webhook, Request $request, string $reason): void
    {
        $delivery = InboundWebhookDelivery::query()->create([
            'inbound_webhook_id' => $webhook->id,
            'idempotency_key' => 'rejected:'.Str::uuid()->toString(),
            'source_ip' => $request->ip(),
            'headers' => $this->safeHeaders($webhook, $request),
            'payload' => null,
            'payload_bytes' => strlen($request->getContent()),
            'signature_valid' => false,
            'status' => InboundWebhookDeliveryStatus::Rejected,
            'error_message' => $reason,
            'processed_at' => now(),
        ]);

        $this->broadcaster->deliveryUpdated($delivery);
    }

    /**
     * @return array<string, string>
     */
    private function safeHeaders(InboundWebhook $webhook, Request $request): array
    {
        $hidden = array_map('strtolower', array_filter([$webhook->signature_header, ...self::REDACTED_HEADERS]));
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $name = strtolower((string) $name);

            if (in_array($name, $hidden, true) || str_contains($name, 'signature') || str_contains($name, 'token')) {
                $headers[$name] = '[oculto]';

                continue;
            }

            $headers[$name] = Str::limit(implode(', ', (array) $values), 500);
        }

        ksort($headers);

        return $headers;
    }
}
