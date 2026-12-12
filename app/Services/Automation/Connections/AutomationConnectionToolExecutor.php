<?php

declare(strict_types=1);

namespace App\Services\Automation\Connections;

use App\Models\AutomationConnectionAction;
use App\Models\CommercialDocument;
use App\Support\Security\ExternalUrlGuard;
use Illuminate\Support\Str;

final class AutomationConnectionToolExecutor
{
    public function execute(string $actionId, CommercialDocument $document): string
    {
        $action = AutomationConnectionAction::query()
            ->with(['connection', 'fieldMaps'])
            ->findOrFail($actionId);

        if (! $action->enabled || ! $action->connection?->enabled) {
            throw new \RuntimeException('Conexão ou ação desativada.');
        }

        $connection = $action->connection;
        ExternalUrlGuard::validateSafeBaseUrl($connection->base_url);

        $url = rtrim($connection->base_url, '/').'/'.ltrim($action->path, '/');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $safeIps = ExternalUrlGuard::validateSafeHost($host);

        $payload = $this->buildPayload($action, $document);

        $client = ExternalUrlGuard::pinnedHttpClient(
            $connection->timeout_seconds ?? 15,
            $host,
            $safeIps,
        );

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

        $response = match ($method) {
            'POST' => $client->post($url, $payload),
            'PUT' => $client->put($url, $payload),
            'PATCH' => $client->patch($url, $payload),
            default => $client->get($url, $payload),
        };

        if (! $response->successful()) {
            throw new \RuntimeException('A API externa não respondeu com sucesso.');
        }

        $number = $document->number ?? $document->id;

        return "Enviei o documento {$number} para {$connection->name} (ação {$action->name}).";
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AutomationConnectionAction $action, CommercialDocument $document): array
    {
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
