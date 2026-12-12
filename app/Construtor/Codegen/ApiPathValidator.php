<?php

namespace App\Construtor\Codegen;

use App\Construtor\Api\ApiDocumentationCatalog;
use App\Construtor\Schema\ExtTableApiCatalog;

class ApiPathValidator
{
    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
        private readonly ExtTableApiCatalog $extCatalog,
    ) {}

    /**
     * @param  array<string, string>  $files
     * @param  list<string>  $pendingExtSlugs
     * @return list<string>
     */
    public function validate(array $files, array $pendingExtSlugs = []): array
    {
        $errors = [];

        foreach ($files as $path => $content) {
            if (! str_contains($path, '.tsx') && ! str_contains($path, '.jsx') && ! str_contains($path, '.ts')) {
                continue;
            }

            if (preg_match_all("/path:\s*['\"](\/api\/v1[^'\"]*)['\"]/", $content, $matches)) {
                foreach ($matches[1] as $apiPath) {
                    $normalized = $this->normalizeCodegenPath($apiPath);

                    if (! $this->catalog->isAllowedPath($normalized)) {
                        $errors[] = "Endpoint não permitido: {$apiPath} em {$path}";

                        continue;
                    }

                    $method = $this->guessMethod($content, $apiPath);

                    if ($method === null) {
                        continue;
                    }

                    if ($this->isExtCollectionPath($normalized) && ! in_array($method, ['GET', 'POST'], true)) {
                        continue;
                    }

                    if ($this->extCatalog->findIncludingPending($method, $normalized, $pendingExtSlugs) !== null) {
                        continue;
                    }

                    if ($this->catalog->find($method, $normalized) === null) {
                        $errors[] = "Endpoint não documentado: {$method} {$normalized} em {$path}";
                    }
                }
            }
        }

        return $errors;
    }

    private function guessMethod(string $content, string $path): ?string
    {
        $escaped = preg_quote($path, '/');

        if (preg_match("/method:\s*['\"](GET|POST|PUT|PATCH|DELETE)['\"][^}]*path:\s*['\"]{$escaped}['\"]/s", $content, $m)) {
            return $m[1];
        }

        if (preg_match("/path:\s*['\"]{$escaped}['\"][^}]*method:\s*['\"](GET|POST|PUT|PATCH|DELETE)['\"]/s", $content, $m)) {
            return $m[1];
        }

        return 'GET';
    }

    private function normalizeCodegenPath(string $apiPath): string
    {
        $normalized = $this->catalog->normalizePath($apiPath);

        if (preg_match('#^/api/v1/ext/[a-z][a-z0-9_]+/$#', $normalized) === 1) {
            return rtrim($normalized, '/').'/{id}';
        }

        return $normalized;
    }

    private function isExtCollectionPath(string $normalized): bool
    {
        return preg_match('#^/api/v1/ext/[a-z][a-z0-9_]+$#', $normalized) === 1;
    }
}
