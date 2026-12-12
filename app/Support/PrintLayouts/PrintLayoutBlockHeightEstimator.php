<?php

namespace App\Support\PrintLayouts;

use App\Services\PrintLayouts\PrintLayoutPlaceholderResolver;

/**
 * Estima alturas de blocos com as mesmas regras visuais do HTML (pt, padding, linhas).
 * Usado para paginação idêntica entre pré-visualização e PDF.
 */
class PrintLayoutBlockHeightEstimator
{
    /** Altura média de linha de tabela no HTML (~29px @ 96dpi). */
    private const TABLE_ROW_MM = 7.65;

    public function __construct(
        private readonly PrintLayoutPlaceholderResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    public function estimate(array $block, array $data, float $contentWidthMm): float
    {
        $type = $block['type'] ?? 'paragraph';
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? ($type === 'spacer' ? 0 : 8)));

        return match ($type) {
            'paragraph' => $before + $this->estimateParagraph($block, $contentWidthMm) + $after,
            'banner' => $before + $this->estimateBanner($block, $contentWidthMm) + $after,
            'spacer' => (float) ($block['heightMm'] ?? 6),
            'divider' => $before + 1.0 + $after,
            'image' => $before + max(10, (float) ($block['widthMm'] ?? 30) * 0.42) + $after,
            'signature' => $before + 20.0 + $after,
            'qr', 'barcode' => $before + max(16, (float) ($block['sizeMm'] ?? 25)) + $after,
            'list' => $before + (5.2 * max(1, count($block['items'] ?? []))) + $after,
            'table' => $before + $this->estimateTable($block, $data) + $after,
            'kv' => $before + 5.5 + $after,
            'pagenum' => $before + 4.5 + $after,
            'customHtml' => $before + 9.0 + $after,
            'page_break', 'absolute' => 0.0,
            'box' => $this->estimateBox($block, $data, $contentWidthMm),
            'columns' => $this->estimateColumns($block, $data, $contentWidthMm),
            default => $before + 5.5 + $after,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $data
     */
    public function estimateBlocks(array $blocks, array $data, float $contentWidthMm): float
    {
        $height = 0.0;

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $data)) {
                continue;
            }

            $height += $this->estimate($block, $data, $contentWidthMm);
        }

        return $height;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function estimateParagraph(array $block, float $contentWidthMm): float
    {
        $runs = PrintLayoutRunText::withSoftSpaces($block['runs'] ?? []);
        $fontSizePt = 11.0;
        foreach ($runs as $run) {
            if (isset($run['fontSizePt'])) {
                $fontSizePt = (float) $run['fontSizePt'];
                break;
            }
        }

        $lineHeight = max(3.5, $this->ptToMm($fontSizePt) * (float) ($block['lineHeight'] ?? 1.15));
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $width = max(10.0, $contentWidthMm - $indentLeft - $indentRight);
        $plain = $this->plainTextFromRuns($runs);
        $charsPerLine = max(8, (int) floor($width / max(0.45, $this->ptToMm($fontSizePt) * 0.55)));
        $lines = max(1, (int) ceil(mb_strlen($plain) / $charsPerLine));
        $lines = max($lines, substr_count($plain, "\n") + 1);

        return $lines * $lineHeight;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function estimateBanner(array $block, float $contentWidthMm): float
    {
        $padding = PrintLayoutContainerStyle::normalizePadding(
            is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
            4,
        );
        $runs = PrintLayoutRunText::withSoftSpaces($block['runs'] ?? []);
        $fontSizePt = 12.0;
        foreach ($runs as $run) {
            if (isset($run['fontSizePt'])) {
                $fontSizePt = (float) $run['fontSizePt'];
                break;
            }
        }

        $lineH = max(4.0, $this->ptToMm($fontSizePt) * 1.35);
        $innerW = max(10.0, $contentWidthMm - $padding['leftMm'] - $padding['rightMm']);
        $plain = $this->plainTextFromRuns($runs);
        $charsPerLine = max(8, (int) floor($innerW / max(0.5, $this->ptToMm($fontSizePt) * 0.55)));
        $lines = max(1, (int) ceil(mb_strlen($plain) / $charsPerLine));
        $lines = max($lines, substr_count($plain, "\n") + 1);

        return $padding['topMm'] + $padding['bottomMm'] + ($lines * $lineH);
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function estimateTable(array $block, array $data): float
    {
        $dataSource = $block['dataSource'] ?? null;
        $rows = $dataSource ? $this->expandDataSourceRows($dataSource, $data) : ($block['rows'] ?? []);
        $hasHeader = ($block['showHeader'] ?? true) !== false;
        $rowCount = ($hasHeader ? 1 : 0) + count($rows);

        return max(self::TABLE_ROW_MM, $rowCount * self::TABLE_ROW_MM);
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function estimateBox(array $block, array $data, float $contentWidthMm): float
    {
        $padding = PrintLayoutContainerStyle::normalizePadding(
            is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
        );
        $accent = PrintLayoutContainerStyle::normalizeAccentBar(
            is_array($block['accentBar'] ?? null) ? $block['accentBar'] : null,
        );
        $accentExtra = $accent && in_array($accent['side'], ['top', 'bottom'], true) ? $accent['widthMm'] : 0;
        $accentSide = $accent && in_array($accent['side'], ['left', 'right'], true) ? $accent['widthMm'] : 0;
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 8));
        $innerWidth = max(10.0, $contentWidthMm - $padding['leftMm'] - $padding['rightMm'] - $accentSide);
        $inner = $this->estimateBlocks($block['blocks'] ?? [], $data, $innerWidth);

        return $before + $padding['topMm'] + $padding['bottomMm'] + $inner + $accentExtra + $after;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function estimateColumns(array $block, array $data, float $contentWidthMm): float
    {
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 8));
        $gap = (float) ($block['gapMm'] ?? 4);
        $cols = is_array($block['columns'] ?? null) ? $block['columns'] : [];
        $count = max(1, count($cols));
        $available = max(20.0, $contentWidthMm - ($gap * max(0, $count - 1)));
        $sumPct = 0.0;
        $pcts = [];

        foreach ($cols as $col) {
            $pct = max(1.0, (float) ($col['widthPct'] ?? (100 / $count)));
            $pcts[] = $pct;
            $sumPct += $pct;
        }

        if ($sumPct <= 0) {
            $sumPct = 100;
        }

        $maxH = 0.0;
        foreach ($cols as $index => $col) {
            $colW = max(10.0, $available * ($pcts[$index] / $sumPct));
            $maxH = max($maxH, $this->estimateBlocks($col['blocks'] ?? [], $data, $colW));
        }

        return $before + $maxH + $after;
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     */
    private function plainTextFromRuns(array $runs): string
    {
        $plain = '';

        foreach ($runs as $run) {
            $plain .= (string) ($run['text'] ?? '');
        }

        return $plain;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function expandDataSourceRows(mixed $dataSource, array $data): array
    {
        if (! is_string($dataSource) || $dataSource === '') {
            return [];
        }

        $resolved = $data;
        $segments = explode('.', $dataSource);
        $cursor = $resolved;

        foreach ($segments as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return [];
            }

            $cursor = $cursor[$segment];
        }

        return is_array($cursor) ? array_values(array_filter($cursor, is_array(...))) : [];
    }

    private function ptToMm(float $pt): float
    {
        return $pt * 0.352778;
    }
}
