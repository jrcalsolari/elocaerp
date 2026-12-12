<?php

namespace App\Support\PrintLayouts;

/**
 * Helpers compartilhados para estilo de containers (box/banner/page).
 */
final class PrintLayoutContainerStyle
{
    /**
     * @param  array<string, mixed>|null  $padding
     * @return array{topMm: float, rightMm: float, bottomMm: float, leftMm: float}
     */
    public static function normalizePadding(?array $padding, float $fallback = 3.0): array
    {
        $padding ??= [];

        return [
            'topMm' => (float) ($padding['topMm'] ?? $fallback),
            'rightMm' => (float) ($padding['rightMm'] ?? $fallback),
            'bottomMm' => (float) ($padding['bottomMm'] ?? $fallback),
            'leftMm' => (float) ($padding['leftMm'] ?? $fallback),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $border
     * @return array{enabled: bool, color: string, widthPt: float, sides: string}
     */
    public static function normalizeBorder(?array $border): array
    {
        $border ??= [];

        return [
            'enabled' => (bool) ($border['enabled'] ?? false),
            'color' => (string) ($border['color'] ?? '#e5e7eb'),
            'widthPt' => (float) ($border['widthPt'] ?? 0.75),
            'sides' => (string) ($border['sides'] ?? 'TBLR'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $shadow
     * @return array{enabled: bool, color: string, blurMm: float, offsetXMm: float, offsetYMm: float}|null
     */
    public static function normalizeShadow(?array $shadow): ?array
    {
        if (! is_array($shadow) || ($shadow['enabled'] ?? true) === false) {
            return null;
        }

        return [
            'enabled' => true,
            'color' => (string) ($shadow['color'] ?? 'rgba(15, 23, 42, 0.12)'),
            'blurMm' => (float) ($shadow['blurMm'] ?? 2),
            'offsetXMm' => (float) ($shadow['offsetXMm'] ?? 0.5),
            'offsetYMm' => (float) ($shadow['offsetYMm'] ?? 1),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $gradient
     * @return array{from: string, to: string, angle: int}|null
     */
    public static function normalizeGradient(?array $gradient): ?array
    {
        if (! is_array($gradient) || empty($gradient['from']) || empty($gradient['to'])) {
            return null;
        }

        return [
            'from' => (string) $gradient['from'],
            'to' => (string) $gradient['to'],
            'angle' => (int) ($gradient['angle'] ?? 135),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $accent
     * @return array{side: string, widthMm: float, color: string}|null
     */
    public static function normalizeAccentBar(?array $accent): ?array
    {
        if (! is_array($accent) || empty($accent['color'])) {
            return null;
        }

        $side = (string) ($accent['side'] ?? 'left');

        if (! in_array($side, ['left', 'top', 'right', 'bottom'], true)) {
            $side = 'left';
        }

        return [
            'side' => $side,
            'widthMm' => (float) ($accent['widthMm'] ?? 2),
            'color' => (string) $accent['color'],
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     */
    public static function containerCss(array $block): string
    {
        $padding = self::normalizePadding($block['paddingMm'] ?? null);
        $border = self::normalizeBorder($block['border'] ?? null);
        $shadow = self::normalizeShadow($block['shadow'] ?? null);
        $gradient = self::normalizeGradient($block['fillGradient'] ?? null);
        $radius = (float) ($block['radiusMm'] ?? 0);
        $fill = $block['fill'] ?? null;

        $parts = [
            sprintf(
                'padding:%smm %smm %smm %smm;',
                $padding['topMm'],
                $padding['rightMm'],
                $padding['bottomMm'],
                $padding['leftMm'],
            ),
            'box-sizing:border-box;',
            'position:relative;',
        ];

        if ($gradient) {
            $parts[] = sprintf(
                'background:linear-gradient(%sdeg, %s, %s);',
                $gradient['angle'],
                $gradient['from'],
                $gradient['to'],
            );
        } elseif (is_string($fill) && $fill !== '') {
            $parts[] = 'background:'.$fill.';';
        }

        if ($border['enabled']) {
            $parts[] = sprintf(
                'border:%spt solid %s;',
                $border['widthPt'],
                $border['color'],
            );
        }

        if ($radius > 0) {
            $parts[] = 'border-radius:'.$radius.'mm;';
        }

        if ($shadow) {
            $parts[] = sprintf(
                'box-shadow:%smm %smm %smm %s;',
                $shadow['offsetXMm'],
                $shadow['offsetYMm'],
                $shadow['blurMm'],
                $shadow['color'],
            );
        }

        $accent = self::normalizeAccentBar($block['accentBar'] ?? null);

        if ($accent) {
            $parts[] = 'overflow:hidden;';
        }

        return implode('', $parts);
    }

    /**
     * Cor sólida efetiva (fallback de gradiente).
     *
     * @param  array<string, mixed>  $block
     */
    public static function solidFill(array $block): ?string
    {
        $gradient = self::normalizeGradient($block['fillGradient'] ?? null);

        if ($gradient) {
            return $gradient['from'];
        }

        $fill = $block['fill'] ?? null;

        return is_string($fill) && $fill !== '' ? $fill : null;
    }
}
