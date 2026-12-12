<?php

namespace App\Http\Controllers\Api\V1\Construtor;

use App\Http\Controllers\Controller;
use App\Models\ConstrutorConnection;
use App\Support\Security\ExternalUrlGuard;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConstrutorConnectionProxyController extends Controller
{
    public function __invoke(Request $request, ConstrutorConnection $connection): JsonResponse
    {
        abort_unless($request->user()?->can('construtor.use'), 403);
        abort_unless($connection->is_active, 404);

        $subPath = '/'.ltrim((string) $request->query('path', '/'), '/');
        $operation = collect($connection->allowed_operations ?? [])
            ->first(fn (array $item) => ($item['path'] ?? '') === $subPath);

        if ($operation === null) {
            return response()->json([
                'message' => 'Operação externa não permitida para esta conexão.',
            ], 422);
        }

        $method = strtoupper((string) ($operation['method'] ?? 'GET'));

        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return response()->json([
                'message' => 'Método HTTP não suportado no proxy Construtor.',
            ], 422);
        }

        $safeIps = ExternalUrlGuard::assertSafeBaseUrl($connection->base_url);

        $url = rtrim($connection->base_url, '/').$subPath;
        $host = (string) parse_url($url, PHP_URL_HOST);
        $http = ExternalUrlGuard::pinnedHttpClient(
            $connection->timeout_seconds ?? config('construtor.external.timeout_seconds', 15),
            $host,
            $safeIps,
        );

        $credentials = $connection->credentials ?? [];

        if ($connection->auth_type === 'bearer' && filled($credentials['token'] ?? null)) {
            $http = $http->withToken($credentials['token']);
        }

        if ($connection->auth_type === 'header' && filled($credentials['header'] ?? null)) {
            $http = $http->withHeaders([
                $credentials['header'] => $credentials['value'] ?? '',
            ]);
        }

        $payload = $request->except('path');
        $body = $request->json()->all();
        if (is_array($body) && $body !== []) {
            $payload = $body;
        }

        /** @var HttpResponse $response */
        $response = match ($method) {
            'GET' => $http->get($url, $payload),
            'POST' => $http->post($url, $payload),
            'PUT' => $http->put($url, $payload),
            'PATCH' => $http->patch($url, $payload),
            'DELETE' => $http->delete($url, $payload),
        };

        if (! $response->successful()) {
            return response()->json([
                'message' => 'Não foi possível consultar a conexão externa.',
            ], 502);
        }

        $rawBody = $response->body();

        if (strlen($rawBody) > config('construtor.external.max_response_bytes', 1_048_576)) {
            return response()->json([
                'message' => 'Resposta externa excedeu o limite permitido.',
            ], 502);
        }

        $json = $response->json();

        if (is_array($json) && array_is_list($json)) {
            return response()->json([
                'data' => $json,
                'meta' => ['total' => count($json), 'current_page' => 1, 'last_page' => 1],
            ]);
        }

        return response()->json(is_array($json) ? $json : ['data' => $json]);
    }
}
