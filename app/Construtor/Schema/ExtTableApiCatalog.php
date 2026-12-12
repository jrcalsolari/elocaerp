<?php

namespace App\Construtor\Schema;

use App\Models\ConstrutorSchemaTable;

class ExtTableApiCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public function endpoints(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        try {
            $tables = ConstrutorSchemaTable::query()->orderBy('slug')->get();
        } catch (\Throwable) {
            return [];
        }

        $endpoints = [];

        foreach ($tables as $table) {
            $base = '/api/v1/ext/'.$table->slug;
            $columns = collect($table->columns())->pluck('name')->filter()->implode(', ');
            $summary = $table->label.' (tabela extensão do construtor de telas)';

            foreach (['GET', 'POST'] as $method) {
                $endpoints[] = [
                    'method' => $method,
                    'path' => $base,
                    'summary' => $summary,
                    'tags' => ['construtor-ext'],
                    'parameters' => $method === 'GET'
                        ? [
                            ['name' => 'q', 'in' => 'query', 'required' => false, 'schema' => 'string'],
                            ['name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => 'integer'],
                        ]
                        : [],
                    'requestBody' => $method === 'POST'
                        ? collect($table->columns())->mapWithKeys(fn (array $col) => [
                            (string) ($col['name'] ?? '') => (string) ($col['type'] ?? 'string'),
                        ])->all()
                        : [],
                ];
            }

            foreach (['GET', 'PATCH', 'DELETE'] as $method) {
                $endpoints[] = [
                    'method' => $method,
                    'path' => $base.'/{id}',
                    'summary' => $summary,
                    'tags' => ['construtor-ext'],
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => 'string'],
                    ],
                    'requestBody' => $method === 'PATCH'
                        ? collect($table->columns())->mapWithKeys(fn (array $col) => [
                            (string) ($col['name'] ?? '') => (string) ($col['type'] ?? 'string'),
                        ])->all()
                        : [],
                ];
            }
        }

        return $endpoints;
    }

    /**
     * @param  list<string>  $extraSlugs
     * @return list<array<string, mixed>>
     */
    public function endpointsForSlugs(array $extraSlugs): array
    {
        $extraSlugs = array_values(array_unique(array_filter($extraSlugs)));

        if ($extraSlugs === []) {
            return [];
        }

        $endpoints = [];

        foreach ($extraSlugs as $slug) {
            $base = '/api/v1/ext/'.$slug;

            foreach (['GET', 'POST'] as $method) {
                $endpoints[] = [
                    'method' => $method,
                    'path' => $base,
                    'summary' => 'Tabela extensão do construtor de telas (pendente)',
                    'tags' => ['construtor-ext'],
                    'parameters' => [],
                    'requestBody' => [],
                ];
            }

            foreach (['GET', 'PATCH', 'DELETE'] as $method) {
                $endpoints[] = [
                    'method' => $method,
                    'path' => $base.'/{id}',
                    'summary' => 'Tabela extensão do construtor de telas (pendente)',
                    'tags' => ['construtor-ext'],
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => 'string'],
                    ],
                    'requestBody' => [],
                ];
            }
        }

        return $endpoints;
    }

    public function isExtPath(string $path): bool
    {
        return (bool) preg_match('#^/api/v1/ext/[a-z][a-z0-9_]*(?:/\{id\}|/[^/]+)?$#', $path)
            || (bool) preg_match('#^/api/v1/ext/[a-z][a-z0-9_]*$#', $path);
    }

    public function slugFromPath(string $path): ?string
    {
        if (preg_match('#^/api/v1/ext/([a-z][a-z0-9_]*)#', $path, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    public function find(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = '/'.trim($path, '/');

        foreach ($this->endpoints() as $endpoint) {
            if ($endpoint['method'] === $method && $this->pathsMatch($endpoint['path'], $path)) {
                return $endpoint;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $pendingSlugs
     */
    public function findIncludingPending(string $method, string $path, array $pendingSlugs = []): ?array
    {
        $found = $this->find($method, $path);

        if ($found !== null) {
            return $found;
        }

        $slug = $this->slugFromPath($path);

        if ($slug === null || ! in_array($slug, $pendingSlugs, true)) {
            return null;
        }

        foreach ($this->endpointsForSlugs([$slug]) as $endpoint) {
            if ($endpoint['method'] === strtoupper($method) && $this->pathsMatch($endpoint['path'], $path)) {
                return $endpoint;
            }
        }

        return null;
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
     * @return list<string>
     */
    public function compactLines(): array
    {
        return collect($this->endpoints())
            ->map(function (array $endpoint) {
                $method = strtoupper((string) ($endpoint['method'] ?? 'GET'));
                $path = (string) ($endpoint['path'] ?? '');
                $summary = trim((string) ($endpoint['summary'] ?? ''));

                return "{$method} {$path} — {$summary}";
            })
            ->values()
            ->all();
    }
}
