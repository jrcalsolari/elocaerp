<?php

namespace App\Support\PrintLayouts;

/**
 * Índice compacto do design para a IA enxergar o canvas como o humano no studio.
 */
final class PrintLayoutDesignIndex
{
    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    public static function summarize(array $design): array
    {
        $rows = [];

        foreach (['header', 'footer'] as $region) {
            foreach (['default', 'first', 'odd', 'even'] as $variant) {
                $blocks = $design[$region][$variant]['blocks'] ?? [];
                if (! is_array($blocks) || $blocks === []) {
                    continue;
                }
                self::walk($blocks, $region, $variant, null, null, $rows);
            }
        }

        self::walk($design['body']['blocks'] ?? [], 'body', 'default', null, null, $rows);
        self::walk($design['absolutes'] ?? [], 'absolutes', 'default', null, null, $rows);

        return $rows;
    }

    /**
     * @param  list<mixed>  $blocks
     * @param  list<array<string, mixed>>  $rows
     */
    private static function walk(
        array $blocks,
        string $region,
        string $variant,
        ?string $parentId,
        ?int $columnIndex,
        array &$rows,
    ): void {
        foreach (array_values($blocks) as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            $id = is_string($block['id'] ?? null) ? $block['id'] : null;
            $type = (string) ($block['type'] ?? 'paragraph');
            $rows[] = [
                'id' => $id,
                'type' => $type,
                'region' => $region,
                'variant' => $variant,
                'parentId' => $parentId,
                'columnIndex' => $columnIndex,
                'index' => $index,
                'paths' => self::extractPaths($block),
                'preview' => self::preview($block),
            ];

            if ($id && isset($block['blocks']) && is_array($block['blocks'])) {
                self::walk($block['blocks'], $region, $variant, $id, null, $rows);
            }

            if ($id && $type === 'columns') {
                foreach ($block['columns'] ?? [] as $ci => $col) {
                    if (is_array($col)) {
                        self::walk($col['blocks'] ?? [], $region, $variant, $id, (int) $ci, $rows);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<string>
     */
    private static function extractPaths(array $block): array
    {
        $paths = [];

        foreach ($block['runs'] ?? [] as $run) {
            if (is_array($run) && ($run['type'] ?? null) === 'placeholder' && is_string($run['path'] ?? null)) {
                $paths[] = $run['path'];
            }
        }

        foreach (['src', 'content', 'namePlaceholder', 'value'] as $field) {
            $value = $block[$field] ?? null;
            if (! is_string($value)) {
                continue;
            }
            if (preg_match_all('/\{\{\s*([^}]+?)\s*\}\}/', $value, $m)) {
                foreach ($m[1] as $path) {
                    $paths[] = trim($path);
                }
            }
        }

        if (($block['type'] ?? null) === 'table' && is_string($block['dataSource'] ?? null)) {
            $paths[] = 'table:'.$block['dataSource'];
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private static function preview(array $block): string
    {
        $parts = [];

        foreach ($block['runs'] ?? [] as $run) {
            if (! is_array($run)) {
                continue;
            }
            if (($run['type'] ?? null) === 'placeholder') {
                $parts[] = '{{'.($run['path'] ?? '').'}}';
            } else {
                $parts[] = (string) ($run['text'] ?? '');
            }
        }

        if ($parts !== []) {
            return mb_substr(trim(implode('', $parts)), 0, 80);
        }

        return match ($block['type'] ?? '') {
            'box' => 'box('.count($block['blocks'] ?? []).' filhos)',
            'columns' => 'columns('.count($block['columns'] ?? []).')',
            'banner' => 'banner',
            'table' => 'table:'.($block['dataSource'] ?? 'static'),
            'spacer' => 'spacer '.($block['heightMm'] ?? '').'mm',
            'image' => (string) ($block['src'] ?? 'image'),
            'kv' => (string) (($block['label'] ?? '').' '.($block['value'] ?? '')),
            default => (string) ($block['type'] ?? ''),
        };
    }
}
