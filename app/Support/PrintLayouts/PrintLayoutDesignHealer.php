<?php

namespace App\Support\PrintLayouts;

/**
 * Corrige desvios comuns da IA em vez de rejeitar o design inteiro.
 */
final class PrintLayoutDesignHealer
{
    /**
     * @param  array<string, mixed>  $design
     * @param  list<string>  $allowedPlaceholderKeys
     * @param  list<string>  $allowedTableSources
     * @return array{design: array<string, mixed>, warnings: list<string>}
     */
    public static function heal(
        array $design,
        array $allowedPlaceholderKeys,
        array $allowedTableSources = [],
    ): array {
        $warnings = [];
        $design = self::mapRegions($design, function (array $block) use ($allowedPlaceholderKeys, $allowedTableSources, &$warnings) {
            return self::healBlock($block, $allowedPlaceholderKeys, $allowedTableSources, $warnings);
        });

        $bodyBlocks = $design['body']['blocks'] ?? [];
        if (is_array($bodyBlocks)) {
            $deduped = self::deduplicateSiblingParagraphs($bodyBlocks);
            if (count($deduped) < count($bodyBlocks)) {
                $warnings[] = 'Parágrafos duplicados removidos automaticamente do corpo.';
                $design['body']['blocks'] = $deduped;
            }
        }

        return [
            'design' => PrintLayoutDesignNormalizer::normalize($design),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  list<string>  $allowedPlaceholderKeys
     * @param  list<string>  $allowedTableSources
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    private static function healBlock(
        array $block,
        array $allowedPlaceholderKeys,
        array $allowedTableSources,
        array &$warnings,
    ): array {
        if (isset($block['listType']) && ! isset($block['listKind'])) {
            $block['listKind'] = $block['listType'] === 'number' ? 'ol' : 'ul';
            unset($block['listType']);
            $warnings[] = 'listType convertido para listKind.';
        }

        if (($block['type'] ?? null) === 'table') {
            $dataSource = $block['dataSource'] ?? null;

            if (is_string($dataSource) && $dataSource !== '' && $allowedTableSources !== []
                && ! in_array($dataSource, $allowedTableSources, true)) {
                $warnings[] = "dataSource '{$dataSource}' inválido — convertido para tabela estática.";
                $block['dataSource'] = null;
            }
        }

        if (isset($block['runs']) && is_array($block['runs'])) {
            $block['runs'] = self::healRuns($block['runs'], $allowedPlaceholderKeys, $warnings);
        }

        if (($block['type'] ?? null) === 'list' && isset($block['items']) && is_array($block['items'])) {
            $block['items'] = array_map(function ($item) use ($allowedPlaceholderKeys, &$warnings) {
                if (! is_array($item)) {
                    return $item;
                }

                if (isset($item['runs']) && is_array($item['runs'])) {
                    $item['runs'] = self::healRuns($item['runs'], $allowedPlaceholderKeys, $warnings);
                }

                return $item;
            }, $block['items']);
        }

        foreach (['src', 'content', 'namePlaceholder', 'value'] as $field) {
            if (! isset($block[$field]) || ! is_string($block[$field])) {
                continue;
            }

            if (preg_match('/^\{\{(.+)\}\}$/', $block[$field], $matches) !== 1) {
                continue;
            }

            $path = $matches[1];

            if ($allowedPlaceholderKeys !== [] && ! in_array($path, $allowedPlaceholderKeys, true)
                && ! self::isKnownDynamicPath($path)) {
                $warnings[] = "Placeholder '{$path}' fora do catálogo em {$field} — removido.";
                $block[$field] = $field === 'value' ? '' : ($field === 'src' ? '{{empresa.logo}}' : '{{documento.numero}}');

                if ($field === 'src' && ! in_array('empresa.logo', $allowedPlaceholderKeys, true)
                    && ! self::isKnownDynamicPath('empresa.logo')) {
                    $block[$field] = '';
                }
            }
        }

        return $block;
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     * @param  list<string>  $allowedPlaceholderKeys
     * @param  list<string>  $warnings
     * @return list<array<string, mixed>>
     */
    private static function healRuns(array $runs, array $allowedPlaceholderKeys, array &$warnings): array
    {
        $healed = [];

        foreach ($runs as $run) {
            if (! is_array($run)) {
                continue;
            }

            if (($run['type'] ?? null) === 'placeholder') {
                $path = (string) ($run['path'] ?? '');

                if ($path === '' || (
                    $allowedPlaceholderKeys !== []
                    && ! in_array($path, $allowedPlaceholderKeys, true)
                    && ! self::isKnownDynamicPath($path)
                )) {
                    $warnings[] = "Placeholder '{$path}' removido dos runs.";

                    continue;
                }

                $healed[] = ['type' => 'placeholder', 'path' => $path];

                continue;
            }

            if (isset($run['fontFamily'])) {
                $normalized = PrintLayoutStyleMap::normalizeFont((string) $run['fontFamily']);

                if ($normalized !== $run['fontFamily']) {
                    $warnings[] = "Fonte '{$run['fontFamily']}' normalizada para {$normalized}.";
                }

                $run['fontFamily'] = $normalized;
            }

            $healed[] = $run;
        }

        return $healed;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  callable(array<string, mixed>): array<string, mixed>  $mapper
     * @return array<string, mixed>
     */
    private static function mapRegions(array $design, callable $mapper): array
    {
        $mapTree = function (array $block) use (&$mapTree, $mapper): array {
            $block = $mapper($block);

            if (isset($block['blocks']) && is_array($block['blocks'])) {
                $block['blocks'] = array_map(
                    fn ($child) => is_array($child) ? $mapTree($child) : $child,
                    $block['blocks'],
                );
            }

            if (($block['type'] ?? null) === 'columns' && isset($block['columns']) && is_array($block['columns'])) {
                $block['columns'] = array_map(function ($col) use ($mapTree) {
                    if (! is_array($col)) {
                        return $col;
                    }

                    $col['blocks'] = array_map(
                        fn ($child) => is_array($child) ? $mapTree($child) : $child,
                        $col['blocks'] ?? [],
                    );

                    return $col;
                }, $block['columns']);
            }

            return $block;
        };

        foreach (['header', 'footer'] as $region) {
            foreach (['default', 'first', 'odd', 'even'] as $variant) {
                $blocks = $design[$region][$variant]['blocks'] ?? [];

                if (! is_array($blocks)) {
                    continue;
                }

                $design[$region][$variant]['blocks'] = array_map(
                    fn ($block) => is_array($block) ? $mapTree($block) : $block,
                    $blocks,
                );
            }
        }

        $bodyBlocks = $design['body']['blocks'] ?? [];

        if (is_array($bodyBlocks)) {
            $design['body']['blocks'] = array_map(
                fn ($block) => is_array($block) ? $mapTree($block) : $block,
                $bodyBlocks,
            );
        }

        $absolutes = $design['absolutes'] ?? [];

        if (is_array($absolutes)) {
            $design['absolutes'] = array_map(
                fn ($block) => is_array($block) ? $mapTree($block) : $block,
                $absolutes,
            );
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private static function deduplicateSiblingParagraphs(array $blocks): array
    {
        $deduped = PrintLayoutStudioLocalMutator::deduplicateParagraphBlocks($blocks);

        return array_map(function (array $block) {
            if (isset($block['blocks']) && is_array($block['blocks'])) {
                $block['blocks'] = self::deduplicateSiblingParagraphs($block['blocks']);
            }

            if (($block['type'] ?? null) === 'columns' && isset($block['columns']) && is_array($block['columns'])) {
                $block['columns'] = array_map(function ($column) {
                    if (! is_array($column) || ! isset($column['blocks']) || ! is_array($column['blocks'])) {
                        return $column;
                    }

                    $column['blocks'] = self::deduplicateSiblingParagraphs($column['blocks']);

                    return $column;
                }, $block['columns']);
            }

            return $block;
        }, $deduped);
    }

    private static function isKnownDynamicPath(string $path): bool
    {
        return in_array($path, ['empresa.logo', 'documento.numero', 'parceiro.nome'], true)
            || str_starts_with($path, 'empresa.');
    }
}
