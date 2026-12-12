<?php

declare(strict_types=1);

/**
 * Corpus local de NF-e reais (não versionado).
 *
 * Aponte ACTIVATION_REAL_XML_DIR ou crie o symlink:
 * tests/fixtures/nfe/external-corpus → pasta com XMLs (ex.: março/2026).
 */
function activationRealXmlCorpusDirectory(): ?string
{
    $candidates = [];

    $fromEnv = env('ACTIVATION_REAL_XML_DIR');
    if (is_string($fromEnv) && $fromEnv !== '') {
        $candidates[] = $fromEnv;
    }

    $candidates[] = base_path('tests/fixtures/nfe/local-corpus');
    $candidates[] = base_path('tests/fixtures/nfe/external-corpus');

    foreach ($candidates as $path) {
        if (! is_string($path) || $path === '' || ! is_dir($path)) {
            continue;
        }

        $resolved = realpath($path);
        if ($resolved !== false && is_readable($resolved)) {
            return $resolved;
        }
    }

    return null;
}

/**
 * @return list<string> caminhos absolutos de arquivos .xml (sem Zone.Identifier)
 */
function activationRealXmlCorpusFiles(?string $directory = null, ?int $limit = null): array
{
    $dir = $directory ?? activationRealXmlCorpusDirectory();

    if ($dir === null) {
        return [];
    }

    $paths = glob($dir.'/*.xml') ?: [];
    $paths = array_values(array_filter(
        $paths,
        static fn (string $path): bool => is_file($path) && ! str_contains(basename($path), 'Zone.Identifier'),
    ));

    sort($paths, SORT_STRING);

    if ($limit !== null && $limit > 0) {
        $paths = array_slice($paths, 0, $limit);
    }

    return $paths;
}

function activationRealXmlCorpusLimit(): int
{
    $limit = (int) env('ACTIVATION_REAL_XML_LIMIT', 20);

    return max(1, min($limit, 200));
}
