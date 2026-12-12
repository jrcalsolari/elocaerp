<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundSignatureAlgorithm;
use App\Enums\InboundSignatureEncoding;
use App\Models\InboundWebhook;
use Illuminate\Http\Request;

/**
 * Confere a assinatura HMAC do corpo bruto recebido.
 *
 * Com header de timestamp configurado, a mensagem assinada é "{timestamp}.{corpo}" (padrão Stripe/Slack),
 * o que impede reenviar um corpo antigo capturado. Comparação em tempo constante (hash_equals).
 */
class SignatureVerifier
{
    /**
     * @return array{valid: bool, reason: ?string}
     */
    public function verify(InboundWebhook $webhook, Request $request): array
    {
        $provided = trim((string) $request->header($webhook->signature_header ?: 'X-Signature', ''));
        if ($provided === '') {
            return ['valid' => false, 'reason' => 'Assinatura ausente.'];
        }

        $timestamp = null;
        if (filled($webhook->timestamp_header)) {
            $timestamp = trim((string) $request->header($webhook->timestamp_header, ''));
            if (! $this->timestampWithinTolerance($timestamp, (int) $webhook->timestamp_tolerance_seconds)) {
                return ['valid' => false, 'reason' => 'Timestamp ausente ou fora da tolerância.'];
            }
        }

        $provided = $this->stripPrefix($provided, $webhook->signature_prefix);
        $message = $this->signedMessage($request->getContent(), $timestamp);

        foreach ($this->acceptedSecrets($webhook) as $secret) {
            $expected = $this->sign($message, $secret, $webhook->signature_algorithm, $webhook->signature_encoding);

            if (hash_equals($expected, $provided)) {
                return ['valid' => true, 'reason' => null];
            }
        }

        return ['valid' => false, 'reason' => 'Assinatura não confere.'];
    }

    public function sign(
        string $message,
        string $secret,
        InboundSignatureAlgorithm $algorithm,
        InboundSignatureEncoding $encoding,
    ): string {
        $raw = hash_hmac($algorithm->value, $message, $secret, true);

        return $encoding === InboundSignatureEncoding::Base64 ? base64_encode($raw) : bin2hex($raw);
    }

    public function signedMessage(string $body, ?string $timestamp): string
    {
        return $timestamp !== null && $timestamp !== '' ? $timestamp.'.'.$body : $body;
    }

    /**
     * @return list<string>
     */
    private function acceptedSecrets(InboundWebhook $webhook): array
    {
        $secrets = [(string) $webhook->signing_secret];

        if (filled($webhook->previous_signing_secret)
            && $webhook->previous_secret_expires_at !== null
            && $webhook->previous_secret_expires_at->isFuture()) {
            $secrets[] = (string) $webhook->previous_signing_secret;
        }

        return array_values(array_filter($secrets, fn (string $secret) => $secret !== ''));
    }

    private function stripPrefix(string $signature, ?string $prefix): string
    {
        if (filled($prefix) && str_starts_with(strtolower($signature), strtolower((string) $prefix))) {
            return substr($signature, strlen((string) $prefix));
        }

        return $signature;
    }

    private function timestampWithinTolerance(string $timestamp, int $tolerance): bool
    {
        if ($timestamp === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        $seconds = (int) $timestamp;
        if ($seconds > 9_999_999_999) {
            $seconds = intdiv($seconds, 1000);
        }

        return abs(now()->getTimestamp() - $seconds) <= max(1, $tolerance);
    }
}
