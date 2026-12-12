<?php

namespace App\Support\PrintLayouts;

use Illuminate\Support\Str;

final class PrintLayoutDesignPatchApplier
{
    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public static function apply(array $design, array $patch): array
    {
        $operations = $patch['operations'] ?? [];

        if (! is_array($operations)) {
            return $design;
        }

        foreach ($operations as $operation) {
            if (! is_array($operation)) {
                continue;
            }

            $design = self::applyOperation($design, $operation);
        }

        return $design;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function applyOperation(array $design, array $operation): array
    {
        $action = $operation['action'] ?? null;

        return match ($action) {
            'add_block' => self::addBlock($design, $operation),
            'remove_block', 'delete_block' => self::removeBlock($design, (string) ($operation['blockId'] ?? '')),
            'duplicate_block' => self::duplicateBlock($design, (string) ($operation['blockId'] ?? '')),
            'update_block' => self::updateBlock($design, $operation),
            'move_block' => self::moveBlock($design, $operation),
            'set_page' => self::setPage($design, $operation),
            'replace_region_blocks' => self::replaceRegionBlocks($design, $operation),
            'clear_region' => self::clearRegion($design, $operation),
            'restyle_region' => self::restyleRegion($design, $operation),
            'apply_theme' => self::applyTheme($design, $operation),
            default => $design,
        };
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function addBlock(array $design, array $operation): array
    {
        $block = $operation['block'] ?? null;

        if (! is_array($block)) {
            return $design;
        }

        $block = self::ensureBlockId($block);
        $afterBlockId = isset($operation['afterBlockId']) && is_string($operation['afterBlockId'])
            ? $operation['afterBlockId']
            : null;

        if ($afterBlockId) {
            return self::insertAfterBlock($design, $afterBlockId, $block);
        }

        $parentId = isset($operation['parentId']) && is_string($operation['parentId'])
            ? $operation['parentId']
            : null;
        $columnIndex = array_key_exists('columnIndex', $operation) && $operation['columnIndex'] !== null
            ? (int) $operation['columnIndex']
            : null;
        $index = array_key_exists('index', $operation) && $operation['index'] !== null
            ? (int) $operation['index']
            : null;

        if ($parentId) {
            return self::insertIntoParent($design, $parentId, $block, $index, $columnIndex);
        }

        $region = is_string($operation['region'] ?? null) ? $operation['region'] : 'body';

        if ($region === 'absolutes') {
            $absolutes = is_array($design['absolutes'] ?? null) ? $design['absolutes'] : [];

            if ($index === null || $index < 0 || $index > count($absolutes)) {
                $absolutes[] = $block;
            } else {
                array_splice($absolutes, $index, 0, [$block]);
            }

            $design['absolutes'] = array_values($absolutes);

            return $design;
        }

        $region = self::normalizeRegionName($region);
        $variant = self::normalizeVariant($operation['variant'] ?? 'default');

        $blocks = self::getBlocks($design, $region, $variant);

        if ($index === null || $index < 0 || $index > count($blocks)) {
            $blocks[] = $block;
        } else {
            array_splice($blocks, $index, 0, [$block]);
        }

        return self::setBlocks($design, $region, $variant, $blocks);
    }

    /**
     * Insere bloco imediatamente após outro (mesma lista de irmãos / mesmo parent).
     *
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function insertAfterBlock(array $design, string $afterBlockId, array $block): array
    {
        if ($afterBlockId === '') {
            return $design;
        }

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $result = self::insertAfterInTree($blocks, $afterBlockId, $block);
            if ($result['changed']) {
                return self::setBlocks($design, $region, $variant, $result['blocks']);
            }
        }

        if (isset($design['absolutes']) && is_array($design['absolutes'])) {
            $result = self::insertAfterInTree($design['absolutes'], $afterBlockId, $block);
            if ($result['changed']) {
                $design['absolutes'] = $result['blocks'];

                return $design;
            }
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $block
     * @return array{blocks: list<array<string, mixed>>, changed: bool}
     */
    private static function insertAfterInTree(array $blocks, string $afterBlockId, array $block): array
    {
        $changed = false;
        $next = [];

        foreach ($blocks as $node) {
            if (! is_array($node)) {
                continue;
            }

            $next[] = $node;

            if (($node['id'] ?? null) === $afterBlockId) {
                $next[] = $block;
                $changed = true;
            }
        }

        if ($changed) {
            return ['blocks' => array_values($next), 'changed' => true];
        }

        $mapped = array_map(function (array $node) use ($afterBlockId, $block, &$changed) {
            return self::mapContainerChildren($node, function (array $children) use ($afterBlockId, $block, &$changed) {
                $inner = self::insertAfterInTree($children, $afterBlockId, $block);
                if ($inner['changed']) {
                    $changed = true;
                }

                return $inner['blocks'];
            });
        }, $blocks);

        return ['blocks' => $mapped, 'changed' => $changed];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    private static function duplicateBlock(array $design, string $blockId): array
    {
        if ($blockId === '') {
            return $design;
        }

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $result = self::duplicateInTree($blocks, $blockId);
            if ($result['changed']) {
                return self::setBlocks($design, $region, $variant, $result['blocks']);
            }
        }

        if (isset($design['absolutes']) && is_array($design['absolutes'])) {
            $result = self::duplicateInTree($design['absolutes'], $blockId);
            if ($result['changed']) {
                $design['absolutes'] = $result['blocks'];

                return $design;
            }
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{blocks: list<array<string, mixed>>, changed: bool}
     */
    private static function duplicateInTree(array $blocks, string $blockId): array
    {
        $changed = false;
        $next = [];

        foreach ($blocks as $node) {
            if (! is_array($node)) {
                continue;
            }

            $next[] = $node;

            if (($node['id'] ?? null) === $blockId) {
                $clone = self::rekeyBlockIds($node);
                $next[] = $clone;
                $changed = true;
            }
        }

        if ($changed) {
            return ['blocks' => array_values($next), 'changed' => true];
        }

        $mapped = array_map(function (array $node) use ($blockId, &$changed) {
            return self::mapContainerChildren($node, function (array $children) use ($blockId, &$changed) {
                $inner = self::duplicateInTree($children, $blockId);
                if ($inner['changed']) {
                    $changed = true;
                }

                return $inner['blocks'];
            });
        }, $blocks);

        return ['blocks' => $mapped, 'changed' => $changed];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function rekeyBlockIds(array $block): array
    {
        $block['id'] = (string) Str::uuid();

        if (isset($block['blocks']) && is_array($block['blocks'])) {
            $block['blocks'] = array_map(
                fn ($child) => is_array($child) ? self::rekeyBlockIds($child) : $child,
                $block['blocks'],
            );
        }

        if (($block['type'] ?? null) === 'columns' && isset($block['columns']) && is_array($block['columns'])) {
            $block['columns'] = array_map(function ($col) {
                if (! is_array($col)) {
                    return $col;
                }
                $col['blocks'] = array_map(
                    fn ($child) => is_array($child) ? self::rekeyBlockIds($child) : $child,
                    $col['blocks'] ?? [],
                );

                return $col;
            }, $block['columns']);
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    private static function removeBlock(array $design, string $blockId): array
    {
        if ($blockId === '') {
            return $design;
        }

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $result = self::removeFromTree($blocks, $blockId);

            if ($result['removed']) {
                return self::setBlocks($design, $region, $variant, $result['blocks']);
            }
        }

        if (isset($design['absolutes']) && is_array($design['absolutes'])) {
            $result = self::removeFromTree($design['absolutes'], $blockId);

            if ($result['removed']) {
                $design['absolutes'] = $result['blocks'];

                return $design;
            }
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{blocks: list<array<string, mixed>>, removed: bool}
     */
    private static function removeFromTree(array $blocks, string $blockId): array
    {
        $removed = false;
        $next = [];

        foreach ($blocks as $block) {
            if (($block['id'] ?? null) === $blockId) {
                $removed = true;

                continue;
            }

            $mapped = self::mapContainerChildren($block, function (array $children) use ($blockId, &$removed) {
                $inner = self::removeFromTree($children, $blockId);
                if ($inner['removed']) {
                    $removed = true;
                }

                return $inner['blocks'];
            });

            $next[] = $mapped;
        }

        return ['blocks' => array_values($next), 'removed' => $removed];
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function updateBlock(array $design, array $operation): array
    {
        $blockId = (string) ($operation['blockId'] ?? '');
        $changes = $operation['changes'] ?? null;

        if (! is_array($changes) && is_array($operation['props'] ?? null)) {
            $changes = $operation['props'];
        }

        if ($blockId === '' || ! is_array($changes)) {
            return $design;
        }

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $result = self::updateInTree($blocks, $blockId, $changes);

            if ($result['changed']) {
                return self::setBlocks($design, $region, $variant, $result['blocks']);
            }
        }

        if (isset($design['absolutes']) && is_array($design['absolutes'])) {
            $result = self::updateInTree($design['absolutes'], $blockId, $changes);

            if ($result['changed']) {
                $design['absolutes'] = $result['blocks'];

                return $design;
            }
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $changes
     * @return array{blocks: list<array<string, mixed>>, changed: bool}
     */
    private static function updateInTree(array $blocks, string $blockId, array $changes): array
    {
        $changed = false;
        $next = array_map(function (array $block) use ($blockId, $changes, &$changed) {
            if (($block['id'] ?? null) === $blockId) {
                $changed = true;

                return self::mergeBlockChanges($block, $changes);
            }

            return self::mapContainerChildren($block, function (array $children) use ($blockId, $changes, &$changed) {
                $inner = self::updateInTree($children, $blockId, $changes);
                if ($inner['changed']) {
                    $changed = true;
                }

                return $inner['blocks'];
            });
        }, $blocks);

        return ['blocks' => $next, 'changed' => $changed];
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function moveBlock(array $design, array $operation): array
    {
        $blockId = (string) ($operation['blockId'] ?? '');

        if ($blockId === '') {
            return $design;
        }

        $found = null;

        // Extract from wherever it lives
        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $extracted = self::extractFromTree($blocks, $blockId);

            if ($extracted['block'] !== null) {
                $found = $extracted['block'];
                $design = self::setBlocks($design, $region, $variant, $extracted['blocks']);
                break;
            }
        }

        if ($found === null && isset($design['absolutes']) && is_array($design['absolutes'])) {
            $extracted = self::extractFromTree($design['absolutes'], $blockId);

            if ($extracted['block'] !== null) {
                $found = $extracted['block'];
                $design['absolutes'] = $extracted['blocks'];
            }
        }

        if ($found === null) {
            return $design;
        }

        $afterBlockId = isset($operation['afterBlockId']) && is_string($operation['afterBlockId'])
            ? $operation['afterBlockId']
            : null;

        if ($afterBlockId !== null && $afterBlockId !== '') {
            return self::insertAfterBlock($design, $afterBlockId, $found);
        }

        $parentId = isset($operation['toParentId']) && is_string($operation['toParentId'])
            ? $operation['toParentId']
            : null;
        $columnIndex = array_key_exists('toColumnIndex', $operation) && $operation['toColumnIndex'] !== null
            ? (int) $operation['toColumnIndex']
            : null;
        $toIndex = array_key_exists('toIndex', $operation) && $operation['toIndex'] !== null
            ? (int) $operation['toIndex']
            : null;

        if ($parentId) {
            return self::insertIntoParent($design, $parentId, $found, $toIndex, $columnIndex);
        }

        $toRegion = self::normalizeRegionName($operation['toRegion'] ?? 'body');
        $toVariant = self::normalizeVariant($operation['toVariant'] ?? 'default');

        if ($toRegion === 'absolutes') {
            $absolutes = is_array($design['absolutes'] ?? null) ? $design['absolutes'] : [];

            if ($toIndex === null || $toIndex < 0 || $toIndex > count($absolutes)) {
                $absolutes[] = $found;
            } else {
                array_splice($absolutes, $toIndex, 0, [$found]);
            }

            $design['absolutes'] = array_values($absolutes);

            return $design;
        }

        $blocks = self::getBlocks($design, $toRegion, $toVariant);

        if ($toIndex === null || $toIndex < 0 || $toIndex > count($blocks)) {
            $blocks[] = $found;
        } else {
            array_splice($blocks, $toIndex, 0, [$found]);
        }

        return self::setBlocks($design, $toRegion, $toVariant, $blocks);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{blocks: list<array<string, mixed>>, block: array<string, mixed>|null}
     */
    private static function extractFromTree(array $blocks, string $blockId): array
    {
        $found = null;
        $next = [];

        foreach ($blocks as $block) {
            if (($block['id'] ?? null) === $blockId) {
                $found = $block;

                continue;
            }

            $mapped = self::mapContainerChildren($block, function (array $children) use ($blockId, &$found) {
                if ($found !== null) {
                    return $children;
                }

                $inner = self::extractFromTree($children, $blockId);

                if ($inner['block'] !== null) {
                    $found = $inner['block'];
                }

                return $inner['blocks'];
            });

            $next[] = $mapped;
        }

        return ['blocks' => array_values($next), 'block' => $found];
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function insertIntoParent(
        array $design,
        string $parentId,
        array $block,
        ?int $index,
        ?int $columnIndex,
    ): array {
        $insert = function (array $parent) use ($block, $index, $columnIndex): array {
            if (($parent['type'] ?? null) === 'columns' && $columnIndex !== null) {
                $columns = is_array($parent['columns'] ?? null) ? $parent['columns'] : [];

                if (! isset($columns[$columnIndex]) || ! is_array($columns[$columnIndex])) {
                    return $parent;
                }

                $kids = is_array($columns[$columnIndex]['blocks'] ?? null)
                    ? $columns[$columnIndex]['blocks']
                    : [];

                if ($index === null || $index < 0 || $index > count($kids)) {
                    $kids[] = $block;
                } else {
                    array_splice($kids, $index, 0, [$block]);
                }

                $columns[$columnIndex]['blocks'] = array_values($kids);
                $parent['columns'] = $columns;

                return $parent;
            }

            $kids = is_array($parent['blocks'] ?? null) ? $parent['blocks'] : [];

            if ($index === null || $index < 0 || $index > count($kids)) {
                $kids[] = $block;
            } else {
                array_splice($kids, $index, 0, [$block]);
            }

            $parent['blocks'] = array_values($kids);

            return $parent;
        };

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $changed = false;
            $next = self::mapTree($blocks, function (array $node) use ($parentId, $insert, &$changed) {
                if (($node['id'] ?? null) === $parentId) {
                    $changed = true;

                    return $insert($node);
                }

                return $node;
            });

            if ($changed) {
                return self::setBlocks($design, $region, $variant, $next);
            }
        }

        return $design;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  callable(array<string, mixed>): array<string, mixed>  $mapper
     * @return list<array<string, mixed>>
     */
    private static function mapTree(array $blocks, callable $mapper): array
    {
        return array_map(function (array $block) use ($mapper) {
            $block = $mapper($block);

            return self::mapContainerChildren($block, fn (array $children) => self::mapTree($children, $mapper));
        }, $blocks);
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $mapChildren
     * @return array<string, mixed>
     */
    private static function mapContainerChildren(array $block, callable $mapChildren): array
    {
        if (isset($block['blocks']) && is_array($block['blocks'])) {
            $block['blocks'] = $mapChildren(array_values(array_filter($block['blocks'], 'is_array')));
        }

        if (($block['type'] ?? null) === 'columns' && isset($block['columns']) && is_array($block['columns'])) {
            $block['columns'] = array_map(function ($col) use ($mapChildren) {
                if (! is_array($col)) {
                    return $col;
                }

                $col['blocks'] = $mapChildren(array_values(array_filter($col['blocks'] ?? [], 'is_array')));

                return $col;
            }, $block['columns']);
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function setPage(array $design, array $operation): array
    {
        $page = $operation['page'] ?? null;

        if (! is_array($page)) {
            return $design;
        }

        $design['page'] ??= [];

        foreach ($page as $key => $value) {
            if ($value === null) {
                unset($design['page'][$key]);

                continue;
            }

            if (is_array($value) && isset($design['page'][$key]) && is_array($design['page'][$key])) {
                $design['page'][$key] = array_replace_recursive($design['page'][$key], $value);

                continue;
            }

            $design['page'][$key] = $value;
        }

        return $design;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function replaceRegionBlocks(array $design, array $operation): array
    {
        $blocks = $operation['blocks'] ?? null;

        if (! is_array($blocks)) {
            return $design;
        }

        $region = self::normalizeRegionName($operation['region'] ?? 'body');
        $variant = self::normalizeVariant($operation['variant'] ?? 'default');
        $normalizedBlocks = array_map(
            fn ($block) => is_array($block) ? self::ensureBlockId($block) : $block,
            $blocks,
        );

        return self::setBlocks($design, $region, $variant, array_values(array_filter(
            $normalizedBlocks,
            fn ($block) => is_array($block),
        )));
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function clearRegion(array $design, array $operation): array
    {
        $region = self::normalizeRegionName($operation['region'] ?? 'body');
        $variant = self::normalizeVariant($operation['variant'] ?? 'default');

        return self::setBlocks($design, $region, $variant, []);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function restyleRegion(array $design, array $operation): array
    {
        $region = self::normalizeRegionName($operation['region'] ?? 'body');
        $variant = self::normalizeVariant($operation['variant'] ?? 'default');
        $runStyle = is_array($operation['runStyle'] ?? null) ? $operation['runStyle'] : [];
        $paragraphStyle = is_array($operation['paragraphStyle'] ?? null) ? $operation['paragraphStyle'] : [];

        $blocks = self::mapTree(
            self::getBlocks($design, $region, $variant),
            fn (array $block) => self::restyleBlock($block, $runStyle, $paragraphStyle),
        );

        return self::setBlocks($design, $region, $variant, $blocks);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function applyTheme(array $design, array $operation): array
    {
        $theme = is_array($operation['theme'] ?? null) ? $operation['theme'] : [];

        $primary = (string) ($theme['primaryColor'] ?? '#1e3a5f');
        $muted = (string) ($theme['mutedColor'] ?? '#6b7280');
        $text = (string) ($theme['textColor'] ?? '#111827');
        $font = PrintLayoutStyleMap::normalizeFont((string) ($theme['fontFamily'] ?? 'Arial'));
        $headerBg = (string) ($theme['accentHeaderBg'] ?? '#eef2ff');
        $divider = (string) ($theme['dividerColor'] ?? '#d1d5db');
        $zebra = (bool) ($theme['tableZebra'] ?? true);
        $compact = (bool) ($theme['compact'] ?? false);

        if ($compact) {
            $design['page'] = array_replace_recursive($design['page'] ?? [], [
                'margin' => [
                    'topMm' => 12,
                    'rightMm' => 12,
                    'bottomMm' => 12,
                    'leftMm' => 12,
                ],
                'headerDistanceMm' => 8,
                'footerDistanceMm' => 8,
            ]);
        }

        foreach (self::regionTargets($design) as [$region, $variant, $blocks]) {
            $next = self::mapTree($blocks, function (array $block) use ($primary, $muted, $text, $font, $headerBg, $divider, $zebra, $compact) {
                return self::applyThemeToBlock($block, $primary, $muted, $text, $font, $headerBg, $divider, $zebra, $compact);
            });

            $design = self::setBlocks($design, $region, $variant, $next);
        }

        return $design;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function applyThemeToBlock(
        array $block,
        string $primary,
        string $muted,
        string $text,
        string $font,
        string $headerBg,
        string $divider,
        bool $zebra,
        bool $compact,
    ): array {
        $type = $block['type'] ?? null;

        if ($type === 'paragraph') {
            $isTitle = ((float) ($block['runs'][0]['fontSizePt'] ?? 11)) >= 14
                || (($block['runs'][0]['bold'] ?? false) === true && ($block['align'] ?? '') === 'center');

            $color = $isTitle ? $primary : $text;
            $size = $compact ? max(9, ((float) ($block['runs'][0]['fontSizePt'] ?? 11)) - 1) : null;

            $block = self::restyleBlock($block, array_filter([
                'fontFamily' => $font,
                'color' => $color,
                'fontSizePt' => $size,
            ], fn ($v) => $v !== null), $compact ? [
                'spaceAfterPt' => min((float) ($block['spaceAfterPt'] ?? 8), 6),
                'lineHeight' => 1.2,
            ] : []);
        }

        if ($type === 'divider') {
            $block['color'] = $divider;
        }

        if ($type === 'table') {
            $block['zebra'] = $zebra;
            $block['borders'] = true;
            $block['border'] = array_replace(
                is_array($block['border'] ?? null) ? $block['border'] : [],
                ['enabled' => true, 'color' => $divider],
            );

            if (isset($block['columns']) && is_array($block['columns'])) {
                $block['columns'] = array_map(function ($column) use ($headerBg, $font, $text) {
                    if (! is_array($column)) {
                        return $column;
                    }

                    $column['headerBackground'] = $headerBg;
                    $column['cellStyle'] = array_replace(
                        is_array($column['cellStyle'] ?? null) ? $column['cellStyle'] : [],
                        ['fontFamily' => $font, 'color' => $text],
                    );

                    return $column;
                }, $block['columns']);
            }
        }

        if ($type === 'pagenum') {
            $block = self::restyleBlock($block, [
                'fontFamily' => $font,
                'color' => $muted,
                'fontSizePt' => 9,
            ], []);
        }

        return $block;
    }

    /**
     * Substitui listas inteiras (runs, blocks…) e faz merge recursivo só em objetos.
     *
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function mergeBlockChanges(array $block, array $changes): array
    {
        $listKeys = ['runs', 'items', 'blocks', 'columns', 'rows'];

        foreach ($changes as $key => $value) {
            if (in_array($key, $listKeys, true) && is_array($value)) {
                $block[$key] = $value;

                continue;
            }

            if (is_array($value) && isset($block[$key]) && is_array($block[$key]) && ! array_is_list($value)) {
                $block[$key] = array_replace_recursive($block[$key], $value);

                continue;
            }

            $block[$key] = $value;
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $runStyle
     * @param  array<string, mixed>  $paragraphStyle
     * @return array<string, mixed>
     */
    private static function restyleBlock(array $block, array $runStyle, array $paragraphStyle): array
    {
        if ($paragraphStyle !== [] && in_array($block['type'] ?? null, ['paragraph', 'list'], true)) {
            $block = array_replace($block, $paragraphStyle);
        }

        if ($runStyle === []) {
            return $block;
        }

        $mapRuns = function (array $runs) use ($runStyle): array {
            return array_map(function ($run) use ($runStyle) {
                if (! is_array($run) || ($run['type'] ?? null) === 'placeholder') {
                    return $run;
                }

                return array_replace($run, $runStyle);
            }, $runs);
        };

        if (isset($block['runs']) && is_array($block['runs'])) {
            $block['runs'] = $mapRuns($block['runs']);
        }

        if (($block['type'] ?? null) === 'list' && isset($block['items']) && is_array($block['items'])) {
            $block['items'] = array_map(function ($item) use ($mapRuns) {
                if (! is_array($item)) {
                    return $item;
                }

                if (isset($item['runs']) && is_array($item['runs'])) {
                    $item['runs'] = $mapRuns($item['runs']);
                }

                return $item;
            }, $block['items']);
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function ensureBlockId(array $block): array
    {
        if (empty($block['id']) || ! is_string($block['id'])) {
            $block['id'] = (string) Str::uuid();
        }

        return $block;
    }

    private static function normalizeRegionName(mixed $region): string
    {
        $value = is_string($region) ? $region : 'body';

        return in_array($value, ['body', 'header', 'footer'], true) ? $value : 'body';
    }

    private static function normalizeVariant(mixed $variant): string
    {
        $value = is_string($variant) ? $variant : 'default';

        return in_array($value, ['default', 'first', 'odd', 'even'], true) ? $value : 'default';
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array{0: string, 1: string, 2: list<array<string, mixed>>}>
     */
    private static function regionTargets(array $design): array
    {
        $targets = [];

        foreach (['header', 'footer'] as $region) {
            foreach (['default', 'first', 'odd', 'even'] as $variant) {
                $targets[] = [$region, $variant, self::getBlocks($design, $region, $variant)];
            }
        }

        $targets[] = ['body', 'default', self::getBlocks($design, 'body', 'default')];

        return $targets;
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function getBlocks(array $design, string $region, string $variant): array
    {
        if ($region === 'body') {
            $blocks = $design['body']['blocks'] ?? [];

            return is_array($blocks) ? array_values(array_filter($blocks, 'is_array')) : [];
        }

        $blocks = $design[$region][$variant]['blocks'] ?? [];

        return is_array($blocks) ? array_values(array_filter($blocks, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private static function setBlocks(array $design, string $region, string $variant, array $blocks): array
    {
        if ($region === 'body') {
            $design['body'] ??= [];
            $design['body']['blocks'] = array_values($blocks);

            return $design;
        }

        $design[$region] ??= [];
        $design[$region][$variant] ??= [];
        $design[$region][$variant]['blocks'] = array_values($blocks);

        return $design;
    }
}
