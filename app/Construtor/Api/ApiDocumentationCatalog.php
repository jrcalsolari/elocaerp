<?php

namespace App\Construtor\Api;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class ApiDocumentationCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public function endpoints(): array
    {
        $cacheKey = config('construtor.api_catalog_cache_key', 'construtor.api_documentation');

        return Cache::remember($cacheKey, 3600, fn () => $this->build());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(): array
    {
        try {
            $openApi = app(Generator::class)
                ->generate(Scramble::getGeneratorConfig(Scramble::DEFAULT_API))
                ->spec();

            $fromOpenApi = $this->fromOpenApi($openApi);

            if ($fromOpenApi !== []) {
                return $fromOpenApi;
            }
        } catch (\Throwable) {
            // Scramble may fail without DB; route scan is the reliable fallback.
        }

        return $this->fromRoutes();
    }

    /**
     * @param  array<string, mixed>  $openApi
     * @return list<array<string, mixed>>
     */
    private function fromOpenApi(array $openApi): array
    {
        $prefix = '/'.trim((string) config('construtor.allowed_api_prefix', 'api/v1'), '/');
        $endpoints = [];

        foreach ($openApi['paths'] ?? [] as $path => $methods) {
            if (! is_array($methods)) {
                continue;
            }

            $fullPath = Str::startsWith($path, '/')
                ? $prefix.$path
                : $prefix.'/'.$path;

            if (! $this->isAllowedPath($fullPath)) {
                continue;
            }

            foreach ($methods as $method => $operation) {
                if (! is_array($operation) || in_array(strtoupper($method), ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $endpoints[] = $this->normalizeEndpoint(
                    strtoupper($method),
                    $fullPath,
                    $operation,
                );
            }
        }

        return $this->uniqueEndpoints($endpoints);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fromRoutes(): array
    {
        $prefix = trim((string) config('construtor.allowed_api_prefix', 'api/v1'), '/');
        $endpoints = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, $prefix.'/') && $uri !== $prefix) {
                continue;
            }

            $path = '/'.ltrim($uri, '/');

            if (! $this->isAllowedPath($path)) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $endpoints[] = $this->normalizeEndpoint(
                    strtoupper($method),
                    $path,
                    [
                        'operationId' => $route->getName(),
                        'summary' => '',
                        'parameters' => $this->pathParametersFromUri($path),
                    ],
                );
            }
        }

        return $this->uniqueEndpoints($endpoints);
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function normalizeEndpoint(string $method, string $path, array $operation): array
    {
        $parameters = [];

        foreach ($operation['parameters'] ?? [] as $parameter) {
            if (! is_array($parameter)) {
                continue;
            }

            $parameters[] = [
                'name' => $parameter['name'] ?? '',
                'in' => $parameter['in'] ?? 'query',
                'required' => (bool) ($parameter['required'] ?? false),
                'schema' => $parameter['schema']['type'] ?? ($parameter['schema']['format'] ?? 'string'),
            ];
        }

        $requestBody = [];

        if (isset($operation['requestBody']['content']['application/json']['schema']['properties'])) {
            foreach ($operation['requestBody']['content']['application/json']['schema']['properties'] as $name => $schema) {
                $requestBody[$name] = is_array($schema)
                    ? ($schema['type'] ?? 'string')
                    : 'string';
            }
        }

        return [
            'operationId' => $operation['operationId'] ?? null,
            'method' => $method,
            'path' => $path,
            'summary' => $operation['summary'] ?? ($operation['description'] ?? ''),
            'tags' => $operation['tags'] ?? [],
            'parameters' => $parameters,
            'requestBody' => $requestBody,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pathParametersFromUri(string $path): array
    {
        preg_match_all('/\{([^}]+)\}/', $path, $matches);

        return collect($matches[1] ?? [])
            ->map(fn (string $name) => [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => 'string',
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $endpoints
     * @return list<array<string, mixed>>
     */
    private function uniqueEndpoints(array $endpoints): array
    {
        $unique = [];

        foreach ($endpoints as $endpoint) {
            $key = strtoupper($endpoint['method']).':'.$endpoint['path'];
            $unique[$key] = $endpoint;
        }

        return array_values($unique);
    }

    public function isAllowedPath(string $path): bool
    {
        $prefix = '/'.trim((string) config('construtor.allowed_api_prefix', 'api/v1'), '/');

        if (! str_starts_with($path, $prefix)) {
            return false;
        }

        foreach (config('construtor.excluded_api_paths', []) as $excluded) {
            if (str_starts_with($path, $excluded)) {
                return false;
            }
        }

        return true;
    }

    public function find(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = $this->normalizePath($path);

        foreach ($this->endpoints() as $endpoint) {
            if ($endpoint['method'] === $method && $this->pathsMatch($endpoint['path'], $path)) {
                return $endpoint;
            }
        }

        return null;
    }

    public function normalizePath(string $path): string
    {
        $path = preg_replace('/[?#].*$/', '', str_replace('\\', '/', $path)) ?? $path;
        $path = '/'.trim($path, '/');

        if (! str_starts_with($path, '/api/')) {
            $prefix = '/'.trim((string) config('construtor.allowed_api_prefix', 'api/v1'), '/');
            $path = $prefix.'/'.ltrim($path, '/');
        }

        return '/'.trim($path, '/');
    }

    private function pathsMatch(string $template, string $actual): bool
    {
        if ($template === $actual) {
            return true;
        }

        $pattern = preg_replace('/\{[^}]+\}/', '[^/]+', $template);
        $pattern = '#^'.str_replace('/', '\/', $pattern).'$#';

        return (bool) preg_match($pattern, $actual);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAiContext(): array
    {
        $endpoints = $this->endpoints();

        $compact = collect($endpoints)
            ->map(fn (array $endpoint) => $this->compactEndpointLine($endpoint))
            ->values()
            ->all();

        return [
            'apiPrefix' => '/'.trim((string) config('construtor.allowed_api_prefix', 'api/v1'), '/'),
            'catalogNote' => 'Lista compacta de endpoints ERP v1. Qualquer linha aqui pode ser usada em requestApi.',
            'endpointCount' => count($compact),
            'endpointsCompact' => $compact,
        ];
    }

    /**
     * @param  array<string, mixed>  $endpoint
     */
    private function compactEndpointLine(array $endpoint): string
    {
        $method = strtoupper((string) ($endpoint['method'] ?? 'GET'));
        $path = (string) ($endpoint['path'] ?? '');
        $summary = trim((string) ($endpoint['summary'] ?? ''));

        $queryParams = collect($endpoint['parameters'] ?? [])
            ->filter(fn (array $param) => ($param['in'] ?? '') === 'query')
            ->pluck('name')
            ->filter()
            ->implode(', ');

        $body = is_array($endpoint['requestBody'] ?? null)
            ? implode(', ', array_keys($endpoint['requestBody']['properties'] ?? $endpoint['requestBody']))
            : '';

        $parts = array_filter([
            $summary !== '' ? $summary : null,
            $queryParams !== '' ? "query: {$queryParams}" : null,
            $body !== '' ? "body: {$body}" : null,
        ]);

        $detail = $parts !== [] ? ' — '.implode(' | ', $parts) : '';

        return "{$method} {$path}{$detail}";
    }
}
