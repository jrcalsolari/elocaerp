<?php

namespace App\Support\PrintLayouts;

use App\Enums\PrintDocumentType;

final class PrintLayoutDesignValidator
{
    private const ALLOWED_BLOCK_TYPES = [
        'paragraph',
        'list',
        'table',
        'kv',
        'signature',
        'image',
        'qr',
        'barcode',
        'divider',
        'page_break',
        'pagenum',
        'box',
        'columns',
        'banner',
        'spacer',
        'absolute',
        'customHtml',
    ];

    /**
     * @param  array<string, mixed>  $design
     * @param  list<string>  $allowedPlaceholderKeys
     * @param  list<string>  $allowedTableSources
     * @return list<string>
     */
    public static function errors(
        array $design,
        PrintDocumentType $type,
        array $allowedPlaceholderKeys = [],
        array $allowedTableSources = [],
    ): array {
        $errors = [];
        $allowedKeys = $allowedPlaceholderKeys !== []
            ? $allowedPlaceholderKeys
            : PrintLayoutFieldCatalog::allowedKeys($type);
        $allowedSources = $allowedTableSources !== []
            ? $allowedTableSources
            : array_column(PrintLayoutFieldCatalog::tableSourcesForType($type), 'key');

        $json = json_encode($design);

        if ($json !== false && strlen($json) > 2 * 1024 * 1024) {
            $errors[] = 'O design excede o limite de 2 MB.';
        }

        foreach (self::walkBlocks($design) as $block) {
            $blockType = $block['type'] ?? null;

            if (! is_string($blockType) || ! in_array($blockType, self::ALLOWED_BLOCK_TYPES, true)) {
                $errors[] = 'Tipo de bloco inválido: '.((string) $blockType);

                continue;
            }

            if ($blockType === 'table') {
                $dataSource = $block['dataSource'] ?? null;

                if (is_string($dataSource) && $dataSource !== '' && ! in_array($dataSource, $allowedSources, true)) {
                    $errors[] = "Fonte de tabela inválida: {$dataSource}";
                }
            }

            if ($blockType === 'columns') {
                $cols = $block['columns'] ?? [];

                if (! is_array($cols) || count($cols) < 2 || count($cols) > 3) {
                    $errors[] = 'Bloco columns deve ter 2 ou 3 colunas.';
                }
            }

            if ($blockType === 'spacer' && ((float) ($block['heightMm'] ?? 0)) <= 0) {
                $errors[] = 'Bloco spacer requer heightMm > 0.';
            }

            foreach (self::collectPlaceholderPaths($block) as $path) {
                if (! in_array($path, $allowedKeys, true) && ! self::isKnownDynamicPath($path)) {
                    $errors[] = "Placeholder fora do catálogo: {$path}";
                }
            }

            foreach (self::collectFontFamilies($block) as $font) {
                if (! in_array($font, PrintLayoutStyleMap::FONT_WHITELIST, true)) {
                    $errors[] = "Fonte não permitida: {$font}";
                }
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function walkBlocks(array $design): array
    {
        $blocks = [];

        foreach (['header', 'footer'] as $region) {
            foreach (['default', 'first', 'odd', 'even'] as $variant) {
                foreach ($design[$region][$variant]['blocks'] ?? [] as $block) {
                    if (is_array($block)) {
                        self::collectNested($block, $blocks);
                    }
                }
            }
        }

        foreach ($design['body']['blocks'] ?? [] as $block) {
            if (is_array($block)) {
                self::collectNested($block, $blocks);
            }
        }

        foreach ($design['absolutes'] ?? [] as $block) {
            if (is_array($block)) {
                self::collectNested($block, $blocks);
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  list<array<string, mixed>>  $out
     */
    private static function collectNested(array $block, array &$out): void
    {
        $out[] = $block;

        if (isset($block['blocks']) && is_array($block['blocks'])) {
            foreach ($block['blocks'] as $child) {
                if (is_array($child)) {
                    self::collectNested($child, $out);
                }
            }
        }

        if (($block['type'] ?? null) === 'columns' && isset($block['columns']) && is_array($block['columns'])) {
            foreach ($block['columns'] as $col) {
                if (! is_array($col)) {
                    continue;
                }

                foreach ($col['blocks'] ?? [] as $child) {
                    if (is_array($child)) {
                        self::collectNested($child, $out);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<string>
     */
    private static function collectPlaceholderPaths(array $block): array
    {
        $paths = [];

        $collectRuns = function (array $runs) use (&$paths): void {
            foreach ($runs as $run) {
                if (! is_array($run)) {
                    continue;
                }

                if (($run['type'] ?? null) === 'placeholder' && is_string($run['path'] ?? null)) {
                    $paths[] = $run['path'];
                }
            }
        };

        if (isset($block['runs']) && is_array($block['runs'])) {
            $collectRuns($block['runs']);
        }

        if (($block['type'] ?? null) === 'list' && isset($block['items']) && is_array($block['items'])) {
            foreach ($block['items'] as $item) {
                if (is_array($item) && isset($item['runs']) && is_array($item['runs'])) {
                    $collectRuns($item['runs']);
                }
            }
        }

        foreach (['src', 'content', 'namePlaceholder', 'value'] as $field) {
            $value = $block[$field] ?? null;

            if (is_string($value) && preg_match('/^\{\{(.+)\}\}$/', $value, $matches) === 1) {
                $paths[] = $matches[1];
            }
        }

        return $paths;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<string>
     */
    private static function collectFontFamilies(array $block): array
    {
        $fonts = [];

        $collectRuns = function (array $runs) use (&$fonts): void {
            foreach ($runs as $run) {
                if (! is_array($run) || ($run['type'] ?? null) === 'placeholder') {
                    continue;
                }

                if (isset($run['fontFamily']) && is_string($run['fontFamily'])) {
                    $fonts[] = PrintLayoutStyleMap::normalizeFont($run['fontFamily']);
                }
            }
        };

        if (isset($block['runs']) && is_array($block['runs'])) {
            $collectRuns($block['runs']);
        }

        if (($block['type'] ?? null) === 'list' && isset($block['items']) && is_array($block['items'])) {
            foreach ($block['items'] as $item) {
                if (is_array($item) && isset($item['runs']) && is_array($item['runs'])) {
                    $collectRuns($item['runs']);
                }
            }
        }

        return $fonts;
    }

    private static function isKnownDynamicPath(string $path): bool
    {
        return in_array($path, ['empresa.logo', 'documento.numero', 'parceiro.nome'], true)
            || str_starts_with($path, 'empresa.');
    }
}
