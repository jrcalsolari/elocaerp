<?php

namespace App\Support\PrintLayouts;

final class PrintLayoutDesignNormalizer
{
    /**
     * @param  array<string, mixed>|null  $design
     * @return array<string, mixed>
     */
    public static function normalize(?array $design): array
    {
        $design ??= [];

        $page = $design['page'] ?? [];

        return [
            'version' => 1,
            'page' => [
                'widthMm' => (float) ($page['widthMm'] ?? 210),
                'heightMm' => (float) ($page['heightMm'] ?? 297),
                'orientation' => $page['orientation'] ?? 'portrait',
                'margin' => [
                    'topMm' => (float) ($page['margin']['topMm'] ?? 25),
                    'rightMm' => (float) ($page['margin']['rightMm'] ?? 20),
                    'bottomMm' => (float) ($page['margin']['bottomMm'] ?? 25),
                    'leftMm' => (float) ($page['margin']['leftMm'] ?? 20),
                ],
                'headerDistanceMm' => (float) ($page['headerDistanceMm'] ?? 12.5),
                'footerDistanceMm' => (float) ($page['footerDistanceMm'] ?? 12.5),
                'repeatHeader' => (bool) ($page['repeatHeader'] ?? false),
                'differentFirstPage' => (bool) ($page['differentFirstPage'] ?? false),
                'differentOddEven' => (bool) ($page['differentOddEven'] ?? false),
                'background' => $page['background'] ?? '#ffffff',
                'backgroundGradient' => PrintLayoutContainerStyle::normalizeGradient(
                    is_array($page['backgroundGradient'] ?? null) ? $page['backgroundGradient'] : null,
                ),
                'headerBand' => self::normalizeBand($page['headerBand'] ?? null),
                'footerBand' => self::normalizeBand($page['footerBand'] ?? null),
                'watermark' => self::normalizeWatermark($page['watermark'] ?? null),
                'defaultFontFamily' => isset($page['defaultFontFamily'])
                    ? PrintLayoutStyleMap::normalizeFont((string) $page['defaultFontFamily'])
                    : null,
                'defaultFontSizePt' => isset($page['defaultFontSizePt'])
                    ? (float) $page['defaultFontSizePt']
                    : null,
                'defaultLineHeight' => isset($page['defaultLineHeight'])
                    ? (float) $page['defaultLineHeight']
                    : null,
                'defaultColor' => isset($page['defaultColor'])
                    ? (string) $page['defaultColor']
                    : null,
            ],
            'header' => self::normalizeRegion($design['header'] ?? []),
            'footer' => self::normalizeRegion($design['footer'] ?? []),
            'body' => [
                'blocks' => self::normalizeBlocks($design['body']['blocks'] ?? []),
            ],
            'absolutes' => self::normalizeBlocks($design['absolutes'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $region
     * @return array<string, mixed>
     */
    private static function normalizeRegion(array $region): array
    {
        return [
            'default' => ['blocks' => self::normalizeBlocks($region['default']['blocks'] ?? [])],
            'first' => ['blocks' => self::normalizeBlocks($region['first']['blocks'] ?? [])],
            'odd' => ['blocks' => self::normalizeBlocks($region['odd']['blocks'] ?? [])],
            'even' => ['blocks' => self::normalizeBlocks($region['even']['blocks'] ?? [])],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private static function normalizeBlocks(array $blocks): array
    {
        return array_values(array_map(fn (array $block) => self::normalizeBlock($block), array_filter($blocks, 'is_array')));
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function normalizeBlock(array $block): array
    {
        $block['id'] ??= (string) str()->uuid();
        $block['type'] ??= 'paragraph';

        if ($block['type'] === 'paragraph' || $block['type'] === 'list' || $block['type'] === 'banner') {
            $block['runs'] = self::normalizeRuns($block['runs'] ?? []);
        }

        if ($block['type'] === 'table') {
            $block['columns'] ??= [];
            $block['rows'] ??= [];
            $block['showHeader'] ??= true;
            $block['borders'] ??= true;
            $block['zebra'] ??= false;
            $block['dataSource'] ??= null;
        }

        if ($block['type'] === 'box') {
            $block['fill'] ??= null;
            $block['fillGradient'] = PrintLayoutContainerStyle::normalizeGradient(
                is_array($block['fillGradient'] ?? null) ? $block['fillGradient'] : null,
            );
            $rawBorder = is_array($block['border'] ?? null) ? $block['border'] : [];
            // Aceita legado widthMm/style do studio e normaliza para widthPt/sides.
            if (! isset($rawBorder['enabled']) && (isset($rawBorder['widthMm']) || isset($rawBorder['color']))) {
                $rawBorder['enabled'] = true;
                $rawBorder['widthPt'] = isset($rawBorder['widthMm'])
                    ? ((float) $rawBorder['widthMm'] * 2.83465)
                    : ($rawBorder['widthPt'] ?? 0.75);
            }
            $block['border'] = PrintLayoutContainerStyle::normalizeBorder($rawBorder);
            $block['paddingMm'] = PrintLayoutContainerStyle::normalizePadding(
                is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
            );
            $block['radiusMm'] = (float) ($block['radiusMm'] ?? 2);
            $block['shadow'] = PrintLayoutContainerStyle::normalizeShadow(
                is_array($block['shadow'] ?? null) ? $block['shadow'] : null,
            );
            $block['accentBar'] = PrintLayoutContainerStyle::normalizeAccentBar(
                is_array($block['accentBar'] ?? null) ? $block['accentBar'] : null,
            );
            $block['blocks'] = self::normalizeBlocks($block['blocks'] ?? []);
        }

        if ($block['type'] === 'columns') {
            $block['gapMm'] = (float) ($block['gapMm'] ?? 4);
            $align = (string) ($block['verticalAlign'] ?? 'top');
            $block['verticalAlign'] = in_array($align, ['top', 'middle', 'bottom'], true) ? $align : 'top';
            $cols = is_array($block['columns'] ?? null) ? $block['columns'] : [];
            $block['columns'] = array_values(array_map(function ($col) {
                if (! is_array($col)) {
                    return ['widthPct' => 50, 'blocks' => []];
                }

                return [
                    'widthPct' => (float) ($col['widthPct'] ?? 50),
                    'blocks' => self::normalizeBlocks($col['blocks'] ?? []),
                ];
            }, $cols));

            if ($block['columns'] === []) {
                $block['columns'] = [
                    ['widthPct' => 50, 'blocks' => []],
                    ['widthPct' => 50, 'blocks' => []],
                ];
            }
        }

        if ($block['type'] === 'banner') {
            $block['fill'] ??= '#1e3a5f';
            $block['fillGradient'] = PrintLayoutContainerStyle::normalizeGradient(
                is_array($block['fillGradient'] ?? null) ? $block['fillGradient'] : null,
            );
            $block['paddingMm'] = PrintLayoutContainerStyle::normalizePadding(
                is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : ['topMm' => 4, 'rightMm' => 5, 'bottomMm' => 4, 'leftMm' => 5],
                4,
            );
            $block['radiusMm'] = (float) ($block['radiusMm'] ?? 1);
            $block['align'] ??= 'left';
            $block['runs'] = self::normalizeRuns($block['runs'] ?? [
                ['text' => 'Seção', 'bold' => true, 'color' => '#ffffff', 'fontSizePt' => 12, 'fontFamily' => 'Arial'],
            ]);
        }

        if ($block['type'] === 'spacer') {
            $block['heightMm'] = (float) ($block['heightMm'] ?? 6);
        }

        if ($block['type'] === 'absolute') {
            $block['xMm'] = (float) ($block['xMm'] ?? 0);
            $block['yMm'] = (float) ($block['yMm'] ?? 0);
            $block['widthMm'] = (float) ($block['widthMm'] ?? 40);
            $block['zIndex'] = (int) ($block['zIndex'] ?? 1);
            $block['blocks'] = self::normalizeBlocks($block['blocks'] ?? []);
        }

        if ($block['type'] === 'customHtml') {
            $html = (string) ($block['html'] ?? '');
            $block['html'] = PrintLayoutHtmlSanitizer::sanitize($html);
            $block['css'] = PrintLayoutHtmlSanitizer::sanitizeStyle((string) ($block['css'] ?? ''));
        }

        return $block;
    }

    /**
     * @return array{fill: string, heightMm: float}|null
     */
    private static function normalizeBand(mixed $band): ?array
    {
        if (! is_array($band) || empty($band['fill'])) {
            return null;
        }

        return [
            'fill' => (string) $band['fill'],
            'heightMm' => (float) ($band['heightMm'] ?? 8),
        ];
    }

    /**
     * @return array{text: string, color: string, opacity: float, rotateDeg: int}|null
     */
    private static function normalizeWatermark(mixed $watermark): ?array
    {
        if (! is_array($watermark) || empty($watermark['text'])) {
            return null;
        }

        return [
            'text' => (string) $watermark['text'],
            'color' => (string) ($watermark['color'] ?? '#9ca3af'),
            'opacity' => (float) ($watermark['opacity'] ?? 0.15),
            'rotateDeg' => (int) ($watermark['rotateDeg'] ?? -30),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     * @return list<array<string, mixed>>
     */
    private static function normalizeRuns(array $runs): array
    {
        return array_values(array_map(function (array $run) {
            if (($run['type'] ?? null) === 'placeholder') {
                $path = (string) ($run['path'] ?? 'documento.numero');
                if (in_array($path, ['Digite aqui...', 'Digite...'], true)) {
                    return [
                        'text' => $path,
                        'bold' => false,
                        'italic' => false,
                        'underline' => false,
                        'strike' => false,
                        'color' => '#111827',
                        'background' => null,
                        'fontFamily' => PrintLayoutStyleMap::normalizeFont('Arial'),
                        'fontSizePt' => 11.0,
                        'link' => null,
                    ];
                }

                return ['type' => 'placeholder', 'path' => $path];
            }

            return [
                'text' => (string) ($run['text'] ?? ''),
                'bold' => (bool) ($run['bold'] ?? false),
                'italic' => (bool) ($run['italic'] ?? false),
                'underline' => (bool) ($run['underline'] ?? false),
                'strike' => (bool) ($run['strike'] ?? false),
                'color' => $run['color'] ?? '#111827',
                'background' => $run['background'] ?? null,
                'fontFamily' => PrintLayoutStyleMap::normalizeFont($run['fontFamily'] ?? 'Arial'),
                'fontSizePt' => (float) ($run['fontSizePt'] ?? 11),
                'link' => $run['link'] ?? null,
            ];
        }, array_filter($runs, 'is_array')));
    }
}
