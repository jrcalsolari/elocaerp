<?php

namespace App\Construtor\Runtime;

use App\Construtor\Catalog\OperationDefinition;
use App\Models\ConstrutorConnection;
use App\Support\Security\ExternalUrlGuard;

class ExternalHttpExecutor
{
    public function execute(OperationDefinition $definition, ConstrutorConnection $connection, array $filters = [], array $params = []): array
    {
        ExternalUrlGuard::validateSafeBaseUrl($connection->base_url);

        $operation = collect($connection->allowed_operations ?? [])
            ->first(fn (array $item) => 'external.'.$connection->id.'.'.($item['name'] ?? '') === $definition->operation);

        if ($operation === null) {
            throw new \InvalidArgumentException('Operação externa não permitida.');
        }

        $path = $operation['path'] ?? '/';
        $method = strtoupper($operation['method'] ?? 'GET');
        $url = rtrim($connection->base_url, '/').'/'.ltrim($path, '/');

        if (! in_array($method, ['GET', 'HEAD'], true)) {
            throw new \InvalidArgumentException('Somente operações GET/HEAD são permitidas na conexão externa.');
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $safeIps = ExternalUrlGuard::validateSafeHost($host);

        $request = ExternalUrlGuard::pinnedHttpClient(
            $connection->timeout_seconds ?? config('construtor.external.timeout_seconds', 15),
            $host,
            $safeIps,
        );

        $credentials = $connection->credentials ?? [];

        if ($connection->auth_type === 'bearer' && filled($credentials['token'] ?? null)) {
            $request = $request->withToken($credentials['token']);
        }

        if ($connection->auth_type === 'header' && filled($credentials['header'] ?? null)) {
            $request = $request->withHeaders([
                $credentials['header'] => $credentials['value'] ?? '',
            ]);
        }

        $response = match ($method) {
            'HEAD' => $request->head($url, array_merge($filters, $params)),
            default => $request->get($url, array_merge($filters, $params)),
        };

        if (! $response->successful()) {
            throw new \RuntimeException('Não foi possível consultar a conexão externa.');
        }

        $body = $response->body();

        if (strlen($body) > config('construtor.external.max_response_bytes', 1_048_576)) {
            throw new \RuntimeException('Resposta externa excedeu o limite permitido.');
        }

        $json = $response->json();

        return is_array($json) ? $json : ['data' => $json];
    }
}
