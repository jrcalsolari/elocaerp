<?php

declare(strict_types=1);

namespace App\Services\Automation\Connections;

use App\Models\AutomationConnectionAction;
use App\Models\CommercialDocument;
use App\Support\Automation\FlowContext;
use App\Support\Security\ExternalUrlGuard;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class AutomationConnectionHttpClient
{
    private const CIRCUIT_THRESHOLD = 5;

    /**
     * @return array{status: int, body: array<string, mixed>|null, body_text: string, duration_ms: int, error?: string}
     */
    public function call(
        AutomationConnectionAction $action,
        ?CommercialDocument $document,
        ?FlowContext $context = null,
        ?string $runCacheKey = null,
    ): array {
        if (! $action->enabled || ! $action->connection?->enabled) {
            return $this->errorPayload('Conexão ou ação desativada.');
        }

        $connection = $action->connection;
        $circuitKey = 'automation:connection:circuit:'.(string) $connection->id;
        if ((int) Cache::get($circuitKey, 0) >= self::CIRCUIT_THRESHOLD) {
            return $this->errorPayload('Conexão temporariamente pausada após falhas repetidas.');
        }

        if ($runCacheKey !== null && $context !== null) {
            $cached = $context->get("http_cache.{$runCacheKey}");
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            ExternalUrlGuard::validateSafeBaseUrl($connection->base_url);

            $url = rtrim($connection->base_url, '/').'/'.ltrim($action->path, '/');
            $host = (string) parse_url($url, PHP_URL_HOST);
            $safeIps = ExternalUrlGuard::validateSafeHost($host);

            $payload = $this->buildPayload($action, $document);
            $timeout = (int) ($connection->timeout_seconds ?? 15);
            $client = ExternalUrlGuard::pinnedHttpClient($timeout, $host, $safeIps);

            $credentials = $connection->credentials ?? [];
            if ($connection->auth_type === 'bearer' && filled($credentials['token'] ?? null)) {
                $client = $client->withToken($credentials['token']);
            }
            if ($connection->auth_type === 'header' && filled($credentials['header'] ?? null)) {
                $client = $client->withHeaders([
                    $credentials['header'] => $credentials['value'] ?? '',
                ]);
            }

            $method = strtoupper($action->http_method);
            $started = microtime(true);

            $response = $this->sendWithRetries($client, $method, $url, $payload, $action);

            $duration = (int) round((microtime(true) - $started) * 1000);
            $bodyText = $response->body();
            $decoded = $response->json();
            $body = is_array($decoded) ? $decoded : null;

            if (! $response->successful()) {
                $this->recordFailure($circuitKey);

                return [
                    'status' => $response->status(),
                    'body' => $body,
                    'body_text' => mb_substr($bodyText, 0, 8000),
                    'duration_ms' => $duration,
                    'error' => 'A API externa não respondeu com sucesso.',
                ];
            }

            Cache::forget($circuitKey);

            $result = [
                'status' => $response->status(),
                'body' => $body,
                'body_text' => mb_substr($bodyText, 0, 8000),
                'duration_ms' => $duration,
            ];

            if ($runCacheKey !== null && $context !== null) {
                $context->set("http_cache.{$runCacheKey}", $result);
            }

            return $result;
        } catch (\Throwable $exception) {
            $this->recordFailure($circuitKey);

            return $this->errorPayload($exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendWithRetries(
        PendingRequest $client,
        string $method,
        string $url,
        array $payload,
        AutomationConnectionAction $action,
    ): Response {
        $policy = is_array($action->retry_policy) ? $action->retry_policy : [];
        $max = min(3, max(0, (int) ($policy['max'] ?? 2)));

        $attempt = 0;
        /** @var Response $response */
        $response = Http::response('', 500);

        while ($attempt <= $max) {
            $response = match ($method) {
                'POST' => $client->post($url, $payload),
                'PUT' => $client->put($url, $payload),
                'PATCH' => $client->patch($url, $payload),
                'DELETE' => $client->delete($url, $payload),
                default => $client->get($url, $payload),
            };

            if ($response->successful() || ! in_array($response->status(), [429, 502, 503], true)) {
                break;
            }

            $attempt++;
            usleep(200_000 * $attempt);
        }

        return $response;
    }

    private function recordFailure(string $circuitKey): void
    {
        $count = (int) Cache::get($circuitKey, 0) + 1;
        Cache::put($circuitKey, $count, now()->addMinutes(15));
    }

    /**
     * @return array{status: int, body: null, body_text: string, duration_ms: int, error: string}
     */
    private function errorPayload(string $message): array
    {
        return [
            'status' => 0,
            'body' => null,
            'body_text' => '',
            'duration_ms' => 0,
            'error' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AutomationConnectionAction $action, ?CommercialDocument $document): array
    {
        if ($document === null) {
            return [];
        }

        $payload = [];

        foreach ($action->fieldMaps as $map) {
            $value = match ($map->mode) {
                'fixed' => $map->fixed_value,
                'agent_decides' => null,
                default => $this->resolveSourceField($map->source_field, $document),
            };

            if ($value !== null && $value !== '') {
                $payload[$map->target_field] = $value;
            }
        }

        return $payload;
    }

    private function resolveSourceField(string $key, CommercialDocument $document): mixed
    {
        return match ($key) {
            'document.number' => $document->number,
            'document.total' => $document->total,
            'document.id' => $document->id,
            'customer.name' => $document->customer?->partner?->name,
            'carrier.id' => $document->parties->firstWhere('role', 'carrier')?->partner_id,
            default => data_get($document->metadata ?? [], Str::after($key, 'metadata.')),
        };
    }
}
