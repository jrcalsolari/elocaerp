<?php

namespace App\Services\PrintLayouts;

use App\Models\PrintLayout;
use App\Services\ProductLabels\ProductLabelBarcodeRenderer;
use App\Services\ProductLabels\ProductLabelImageLoader;
use App\Services\ProductLabels\ProductLabelQrCodeRenderer;
use App\Support\PrintLayouts\PrintLayoutBlockHeightEstimator;
use App\Support\PrintLayouts\PrintLayoutContainerStyle;
use App\Support\PrintLayouts\PrintLayoutHtmlSanitizer;
use App\Support\PrintLayouts\PrintLayoutRunText;
use App\Support\PrintLayouts\PrintLayoutStyleMap;
use Illuminate\Http\Response;

class PrintLayoutPdfRenderer
{
    /** @var array<string, mixed> */
    private array $design = [];

    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array{widthMm: float, heightMm: float, orientation: string} */
    private array $dimensions = ['widthMm' => 210, 'heightMm' => 297, 'orientation' => 'portrait'];

    private float $contentWidthMm = 170;

    private float $leftMarginMm = 20;

    private float $rightMarginMm = 20;

    private float $topMarginMm = 20;

    private float $bottomMarginMm = 20;

    private float $headerBandMm = 18;

    private float $footerBandMm = 16;

    private bool $recordPagination = false;

    private bool $recordingBodyBlocks = false;

    /** @var list<array{pageNumber: int, breakBeforeBlockIndex: int, bodyOffsetMm: float, bodyWindowMm: float, showHeader: bool}> */
    private array $paginationPages = [];

    private float $paginationBodyOffsetMm = 0.0;

    private int $paginationBlockIndex = 0;

    private int $paginationLastRecordedPage = 0;

    public function __construct(
        private readonly PrintLayoutPlaceholderResolver $resolver,
        private readonly ProductLabelImageLoader $images,
        private readonly ProductLabelQrCodeRenderer $qrCodes,
        private readonly ProductLabelBarcodeRenderer $barcodes,
        private readonly PrintLayoutBlockHeightEstimator $heights,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function build(PrintLayout $layout, array $data): string
    {
        return $this->buildFromDesign($layout->normalizedDesign(), $data);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $data
     */
    public function buildFromDesign(array $design, array $data): string
    {
        $this->resetPaginationRecording();
        $pdf = $this->initializeLayoutContext($design, $data);
        $pdf->AliasNbPages();
        $pdf->SetCompression(true);
        $pdf->AddPage();

        $this->renderBlocks($pdf, $design['body']['blocks'] ?? [], allowPageBreak: true);
        $this->renderAbsoluteLayer($pdf, $design['absolutes'] ?? []);
        $this->renderAbsoluteLayer($pdf, $this->extractInlineAbsolutes($design['body']['blocks'] ?? []));

        return $pdf->Output('S');
    }

    /**
     * Registra quebras reais do PDF (via render) para alinhar a pré-visualização HTML.
     *
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $data
     * @return array{
     *     repeatHeader: bool,
     *     totalPages: int,
     *     totalBodyOffsetMm: float,
     *     pages: list<array{
     *         pageNumber: int,
     *         breakBeforeBlockIndex: int,
     *         bodyOffsetMm: float,
     *         bodyWindowMm: float,
     *         showHeader: bool
     *     }>
     * }
     */
    public function paginationPlan(array $design, array $data): array
    {
        $this->resetPaginationRecording();
        $this->recordPagination = true;
        $this->recordingBodyBlocks = true;

        $pdf = $this->initializeLayoutContext($design, $data);
        $pdf->AddPage();
        $this->ensurePaginationPageRecorded($pdf, 0);

        $this->renderBlocks($pdf, $design['body']['blocks'] ?? [], allowPageBreak: true, trackPagination: true);

        $repeatHeader = (bool) ($design['page']['repeatHeader'] ?? false);
        /** @var list<array{pageNumber: int, breakBeforeBlockIndex: int, bodyOffsetMm: float, bodyWindowMm: float, showHeader: bool}> $pages */
        $pages = $this->paginationPages;
        $totalBodyOffsetMm = $this->paginationBodyOffsetMm;

        $this->resetPaginationRecording();

        if ($pages === []) {
            $pages[] = [
                'pageNumber' => 1,
                'breakBeforeBlockIndex' => 0,
                'bodyOffsetMm' => 0.0,
                'bodyWindowMm' => $this->bodyWindowMm(1),
                'showHeader' => true,
            ];
        }

        return [
            'repeatHeader' => $repeatHeader,
            'totalPages' => count($pages),
            'totalBodyOffsetMm' => $totalBodyOffsetMm,
            'layout' => $this->snapshotLayoutMetrics($design['page']),
            'pages' => $pages,
        ];
    }

    /**
     * Métricas de faixas (header/footer/body) usadas pelo PDF — espelhadas no HTML.
     *
     * @param  array<string, mixed>  $page
     * @return array{
     *     pageWidthMm: float,
     *     pageHeightMm: float,
     *     marginTopMm: float,
     *     marginRightMm: float,
     *     marginBottomMm: float,
     *     marginLeftMm: float,
     *     headerBandMm: float,
     *     footerBandMm: float,
     *     headerDistanceMm: float,
     *     footerDistanceMm: float
     * }
     */
    public function snapshotLayoutMetrics(array $page): array
    {
        return [
            'pageWidthMm' => $this->dimensions['widthMm'],
            'pageHeightMm' => $this->dimensions['heightMm'],
            'marginTopMm' => $this->topMarginMm,
            'marginRightMm' => $this->rightMarginMm,
            'marginBottomMm' => $this->bottomMarginMm,
            'marginLeftMm' => $this->leftMarginMm,
            'headerBandMm' => $this->headerBandMm,
            'footerBandMm' => $this->footerBandMm,
            'headerDistanceMm' => (float) ($page['headerDistanceMm'] ?? 12.5),
            'footerDistanceMm' => (float) ($page['footerDistanceMm'] ?? 12.5),
        ];
    }

    public function onPdfAddPage(PrintLayoutFpdf $pdf): void
    {
        if (! $this->recordPagination || ! $this->recordingBodyBlocks) {
            return;
        }

        $this->ensurePaginationPageRecorded($pdf, $this->paginationBlockIndex);
    }

    private function resetPaginationRecording(): void
    {
        $this->recordPagination = false;
        $this->recordingBodyBlocks = false;
        $this->paginationPages = [];
        $this->paginationBodyOffsetMm = 0.0;
        $this->paginationBlockIndex = 0;
        $this->paginationLastRecordedPage = 0;
    }

    private function ensurePaginationPageRecorded(PrintLayoutFpdf $pdf, int $blockIndex): void
    {
        $pageNumber = $pdf->PageNo();
        if ($this->paginationLastRecordedPage === $pageNumber) {
            return;
        }

        $repeatHeader = (bool) ($this->design['page']['repeatHeader'] ?? false);
        $this->paginationPages[] = [
            'pageNumber' => $pageNumber,
            'breakBeforeBlockIndex' => $blockIndex,
            'bodyOffsetMm' => $this->paginationBodyOffsetMm,
            'bodyWindowMm' => $this->bodyWindowMm($pageNumber),
            'showHeader' => $repeatHeader || $pageNumber === 1,
        ];
        $this->paginationLastRecordedPage = $pageNumber;
    }

    private function trackPaginationAdvance(PrintLayoutFpdf $pdf, float $yBefore, int $pageBefore): void
    {
        $yAfter = $pdf->GetY();
        $pageAfter = $pdf->PageNo();

        if ($pageAfter === $pageBefore) {
            $this->paginationBodyOffsetMm += max(0.0, $yAfter - $yBefore);

            return;
        }

        $this->paginationBodyOffsetMm += max(0.0, $this->bodyBottomLimitMm() - $yBefore);

        for ($page = $pageBefore + 1; $page < $pageAfter; $page++) {
            $this->paginationBodyOffsetMm += $this->bodyWindowMm($page);
        }

        $this->paginationBodyOffsetMm += max(0.0, $yAfter - $this->topContentStartMm($pageAfter));
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $data
     */
    private function initializeLayoutContext(array $design, array $data): PrintLayoutFpdf
    {
        $this->design = $design;
        $this->data = $data;
        $page = $design['page'];
        $this->dimensions = $this->effectivePageDimensions($page);
        $margin = $page['margin'];

        $this->leftMarginMm = (float) $margin['leftMm'];
        $this->rightMarginMm = (float) $margin['rightMm'];
        $this->topMarginMm = (float) $margin['topMm'];
        $this->bottomMarginMm = (float) $margin['bottomMm'];
        $headerDist = (float) ($page['headerDistanceMm'] ?? 12.5);
        $footerDist = (float) ($page['footerDistanceMm'] ?? 12.5);

        $this->contentWidthMm = max(
            40,
            $this->dimensions['widthMm'] - $this->leftMarginMm - $this->rightMarginMm,
        );

        $headerBlocks = $this->resolveRegionBlocks($design['header'], $page, 1);
        $footerBlocks = $this->resolveRegionBlocks($design['footer'], $page, 1);

        $this->headerBandMm = max(
            12,
            $this->heights->estimateBlocks($headerBlocks, $data, $this->contentWidthMm) + $headerDist,
        );
        $this->footerBandMm = max(
            12,
            $this->heights->estimateBlocks($footerBlocks, $data, $this->contentWidthMm) + $footerDist,
        );

        $orientation = $this->dimensions['orientation'] === 'landscape' ? 'L' : 'P';
        $pdf = new PrintLayoutFpdf(
            $this,
            $orientation,
            'mm',
            [$this->dimensions['widthMm'], $this->dimensions['heightMm']],
        );
        $pdf->SetMargins(
            $this->leftMarginMm,
            $this->topMarginMm + $this->headerBandMm,
            $this->rightMarginMm,
        );
        $pdf->SetAutoPageBreak(true, $this->bottomMarginMm + $this->footerBandMm);

        return $pdf;
    }

    private function topContentStartMm(int $pageNumber): float
    {
        $repeatHeader = (bool) ($this->design['page']['repeatHeader'] ?? false);
        $showHeader = $repeatHeader || $pageNumber === 1;

        return $showHeader
            ? $this->topMarginMm + $this->headerBandMm
            : $this->topMarginMm;
    }

    private function bodyWindowMm(int $pageNumber): float
    {
        return max(1, $this->bodyBottomLimitMm() - $this->topContentStartMm($pageNumber));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function toResponse(PrintLayout $layout, array $data, string $filename = 'documento.pdf', bool $inline = true): Response
    {
        $binary = $this->build($layout, $data);
        $disposition = ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    public function drawHeader(PrintLayoutFpdf $pdf): void
    {
        $this->drawPageChrome($pdf);

        $page = $this->design['page'];
        $pageNumber = $pdf->PageNo();
        $repeatHeader = (bool) ($page['repeatHeader'] ?? false);
        $showHeader = $repeatHeader || $pageNumber === 1;

        // Sem repetir: páginas 2+ liberam a faixa do cabeçalho para o corpo.
        $topContent = $showHeader
            ? $this->topMarginMm + $this->headerBandMm
            : $this->topMarginMm;
        $pdf->SetMargins($this->leftMarginMm, $topContent, $this->rightMarginMm);

        if (! $showHeader) {
            $pdf->SetY($this->topMarginMm);

            return;
        }

        $blocks = $this->resolveRegionBlocks($this->design['header'] ?? [], $page, $pageNumber);
        if ($blocks === []) {
            $pdf->SetY($topContent);

            return;
        }

        $pdf->SetY($this->topMarginMm);
        $this->renderBlocks($pdf, $blocks, allowPageBreak: false);
        $pdf->SetY(max($pdf->GetY(), $topContent));
    }

    public function drawFooter(PrintLayoutFpdf $pdf): void
    {
        $page = $this->design['page'];
        $blocks = $this->resolveRegionBlocks($this->design['footer'] ?? [], $page, $pdf->PageNo());
        if ($blocks === []) {
            return;
        }

        $startY = $this->dimensions['heightMm'] - $this->bottomMarginMm - $this->footerBandMm + 2;
        $pdf->SetY($startY);
        $this->renderBlocks($pdf, $blocks, allowPageBreak: false);
    }

    /**
     * @param  array<string, mixed>  $region
     * @param  array<string, mixed>  $page
     * @return list<array<string, mixed>>
     */
    private function resolveRegionBlocks(array $region, array $page, int $pageNumber): array
    {
        $differentFirst = (bool) ($page['differentFirstPage'] ?? false);
        $differentOddEven = (bool) ($page['differentOddEven'] ?? false);

        if ($differentFirst && $pageNumber === 1 && ! empty($region['first']['blocks'])) {
            return $region['first']['blocks'];
        }

        if ($differentOddEven) {
            $isOdd = $pageNumber % 2 === 1;
            $variant = $isOdd ? 'odd' : 'even';
            if (! empty($region[$variant]['blocks'])) {
                return $region[$variant]['blocks'];
            }
        }

        return $region['default']['blocks'] ?? [];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function renderBlocks(PrintLayoutFpdf $pdf, array $blocks, bool $allowPageBreak, bool $trackPagination = false): void
    {
        foreach ($blocks as $block) {
            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $this->data)) {
                continue;
            }

            if ($this->recordPagination && $trackPagination) {
                $this->ensurePaginationPageRecorded($pdf, $this->paginationBlockIndex);
            }

            $yBefore = $pdf->GetY();
            $pageBefore = $pdf->PageNo();
            $type = $block['type'] ?? 'paragraph';
            $atomicTopLevel = $allowPageBreak && ! in_array($type, ['page_break', 'absolute'], true);

            if ($atomicTopLevel) {
                $this->ensureSpaceForBlock($pdf, $block);
            }

            $render = function () use ($pdf, $block, $allowPageBreak, $type): void {
                match ($type) {
                    'paragraph' => $this->renderParagraph($pdf, $block),
                    'list' => $this->renderList($pdf, $block),
                    'table' => $this->renderTable($pdf, $block),
                    'image' => $this->renderImage($pdf, $block),
                    'page_break' => $allowPageBreak ? $pdf->AddPage() : null,
                    'pagenum' => $this->renderPagenum($pdf, $block),
                    'kv' => $this->renderKv($pdf, $block),
                    'signature' => $this->renderSignature($pdf, $block),
                    'qr' => $this->renderQr($pdf, $block),
                    'barcode' => $this->renderBarcode($pdf, $block),
                    'divider' => $this->renderDivider($pdf, $block),
                    'box' => $this->renderBox($pdf, $block),
                    'columns' => $this->renderColumns($pdf, $block),
                    'banner' => $this->renderBanner($pdf, $block),
                    'spacer' => $this->renderSpacer($pdf, $block),
                    'absolute' => null,
                    'customHtml' => $this->renderCustomHtml($pdf, $block),
                    default => null,
                };
            };

            if ($atomicTopLevel) {
                $pdf->withoutAutoPageBreak($render);
            } else {
                $render();
            }

            if ($this->recordPagination && $trackPagination) {
                $this->trackPaginationAdvance($pdf, $yBefore, $pageBefore);
                $this->paginationBlockIndex++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderParagraph(PrintLayoutFpdf $pdf, array $block): void
    {
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 8));
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $indentFirst = (float) ($block['indentFirstMm'] ?? 0);
        $alignName = (string) ($block['align'] ?? 'left');
        $align = $this->fpdfAlign($alignName);
        $width = max(10, $this->contentWidthMm - $indentLeft - $indentRight);

        if ($before > 0) {
            $pdf->Ln($before);
        }

        $runs = PrintLayoutRunText::withSoftSpaces($block['runs'] ?? []);
        $style = $this->dominantRunStyle($runs);
        $lineHeight = max(3.5, $this->ptToMm((float) ($style['fontSizePt'] ?? 11)) * (float) ($block['lineHeight'] ?? 1.15));
        $startX = $this->leftMarginMm + $indentLeft + $indentFirst;
        $usable = max(5, $width - $indentFirst);

        if ($alignName !== 'justify' && $this->writeStyledRunsLine($pdf, $runs, $startX, $usable, $alignName, $lineHeight)) {
            $pdf->SetX($this->leftMarginMm);
            if ($after > 0) {
                $pdf->Ln($after);
            }

            return;
        }

        $plain = $this->runsToPlainText($runs, $alignName);
        $this->applyRunStyle($pdf, $style);
        $pdf->SetX($startX);
        $pdf->MultiCell($usable, $lineHeight, $this->encodeText($plain), 0, $align);
        $pdf->SetX($this->leftMarginMm);

        if ($after > 0) {
            $pdf->Ln($after);
        }
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderList(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->applyBlockSpacingBefore($pdf, $block);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $kind = ($block['listKind'] ?? 'ul') === 'ol' ? 'ol' : 'ul';
        $index = 1;

        foreach ($block['items'] ?? [] as $item) {
            $level = (int) ($item['level'] ?? 0);
            $indent = $indentLeft + 8 + ($level * 6);
            $bullet = $kind === 'ol' ? $index.'. ' : chr(149).' ';
            $text = $bullet.$this->runsToPlainText($item['runs'] ?? []);
            $pdf->SetFont('Arial', '', 11);
            $pdf->SetTextColor(17, 24, 39);
            $pdf->SetX($this->leftMarginMm + $indent);
            $pdf->MultiCell(max(10, $this->contentWidthMm - $indent - $indentRight), 5, $this->encodeText($text), 0, 'L');
            $index++;
        }

        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderTable(PrintLayoutFpdf $pdf, array $block): void
    {
        $columns = array_values(array_filter($block['columns'] ?? [], fn ($col) => ($col['visible'] ?? true)));
        if ($columns === []) {
            return;
        }

        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 8));
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $tableWidthPct = max(20, min(100, (int) ($block['widthPct'] ?? 100)));
        $tableWidth = ($this->contentWidthMm - $indentLeft - $indentRight) * ($tableWidthPct / 100);
        $colWidths = $this->columnWidthsMm($columns, $tableWidth);
        $border = $this->normalizeTableBorder($block);
        $hasHeader = ($block['showHeader'] ?? true) !== false;
        $dataSource = $block['dataSource'] ?? null;
        $rows = $dataSource ? $this->expandDataSource((string) $dataSource) : ($block['rows'] ?? []);
        $colCount = count($columns);
        $rowCount = ($hasHeader ? 1 : 0) + count($rows);
        $alignOffset = match ($block['align'] ?? 'left') {
            'center' => max(0, ($this->contentWidthMm - $indentLeft - $indentRight - $tableWidth) / 2),
            'right' => max(0, $this->contentWidthMm - $indentLeft - $indentRight - $tableWidth),
            default => 0,
        };
        $startX = $this->leftMarginMm + $indentLeft + $alignOffset;

        if ($before > 0) {
            $pdf->Ln($before);
        }

        $this->applyTableBorderStyle($pdf, $border);
        $cellPadding = $this->defaultTableCellPadding();
        $headerFontPt = is_string($dataSource) && $dataSource !== '' ? 10.0 : 9.0;
        $bodyFontPt = 10.0;
        foreach ($columns as $col) {
            $style = is_array($col['cellStyle'] ?? null) ? $col['cellStyle'] : [];
            $bodyFontPt = max($bodyFontPt, (float) ($style['fontSizePt'] ?? 10));
        }
        $headerRowHeight = $this->tableRowHeightMm($headerFontPt, $cellPadding);
        $bodyRowHeight = $this->tableRowHeightMm($bodyFontPt, $cellPadding);

        if ($hasHeader) {
            $pdf->SetX($startX);
            $uppercaseHeaders = is_string($dataSource) && $dataSource !== '';
            foreach ($columns as $i => $col) {
                $label = (string) ($col['label'] ?? '');
                if ($uppercaseHeaders) {
                    $label = mb_strtoupper($label, 'UTF-8');
                }
                $headerRun = is_array($col['headerRuns'][0] ?? null) ? $col['headerRuns'][0] : [];
                $font = $this->mapFont((string) ($headerRun['fontFamily'] ?? 'Arial'));
                $size = (float) ($headerRun['fontSizePt'] ?? $headerFontPt);
                $style = (($headerRun['bold'] ?? true) ? 'B' : '').(($headerRun['italic'] ?? false) ? 'I' : '');
                $pdf->SetFont($font, $style, max(6, $size));
                if (! empty($headerRun['color']) && is_string($headerRun['color'])) {
                    [$r, $g, $b] = $this->hexToRgb($headerRun['color']);
                    $pdf->SetTextColor($r, $g, $b);
                } else {
                    $pdf->SetTextColor(17, 24, 39);
                }
                $headerBg = (string) ($col['headerBackground'] ?? '#f9fafb');
                $this->applyFillColor($pdf, $headerBg !== '' ? $headerBg : '#f9fafb');
                $this->applyTableBorderStyle($pdf, $border);
                $this->writeTableCell(
                    $pdf,
                    $colWidths[$i],
                    $headerRowHeight,
                    $label,
                    $this->tableCellBorderSides($border, 0, $i, $rowCount, $colCount),
                    $this->fpdfAlign($col['align'] ?? 'left'),
                    true,
                    $this->normalizeVerticalAlign($col['verticalAlign'] ?? 'middle'),
                    $cellPadding,
                );
            }
            $pdf->Ln($headerRowHeight);
        }

        $rowIndex = 0;
        foreach ($rows as $row) {
            $pdf->SetX($startX);
            $gridRowIndex = ($hasHeader ? 1 : 0) + $rowIndex;
            $zebra = ($block['zebra'] ?? false) && $rowIndex % 2 === 1;
            $rowHeight = $bodyRowHeight;
            $cellTexts = [];

            foreach ($columns as $i => $col) {
                $field = $col['field'] ?? '';
                $cell = is_array($row) ? ($row[$field] ?? $row[$i] ?? '') : '';
                $cellTexts[$i] = $this->cellToPlainText($cell, $col['format'] ?? 'text');
                $rowHeight = max(
                    $rowHeight,
                    $this->estimateCellHeight($pdf, $cellTexts[$i], $colWidths[$i], $col, $cellPadding),
                );
            }

            foreach ($columns as $i => $col) {
                $cell = is_array($row) ? ($row[$col['field'] ?? ''] ?? $row[$i] ?? '') : '';
                $text = $cellTexts[$i];
                $cellAlign = is_array($cell) ? ($cell['align'] ?? $col['align'] ?? 'left') : ($col['align'] ?? 'left');
                $cellVerticalAlign = is_array($cell)
                    ? ($cell['verticalAlign'] ?? $col['verticalAlign'] ?? 'middle')
                    : ($col['verticalAlign'] ?? 'middle');
                $cellBackground = is_array($cell) ? ($cell['background'] ?? null) : null;
                if (! is_string($cellBackground) || $cellBackground === '') {
                    $cellBackground = $zebra ? '#f9fafb' : null;
                }
                $fill = $cellBackground !== null;
                if ($fill) {
                    $this->applyFillColor($pdf, $cellBackground);
                }
                $this->applyColumnCellStyle($pdf, $col);
                $this->applyTableBorderStyle($pdf, $border);
                $this->writeTableCell(
                    $pdf,
                    $colWidths[$i],
                    $rowHeight,
                    $text,
                    $this->tableCellBorderSides($border, $gridRowIndex, $i, $rowCount, $colCount),
                    $this->fpdfAlign($cellAlign),
                    $fill,
                    $this->normalizeVerticalAlign($cellVerticalAlign),
                    $cellPadding,
                );
            }
            $pdf->Ln($rowHeight);
            $rowIndex++;
        }

        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetX($this->leftMarginMm);
        if ($after > 0) {
            $pdf->Ln($after);
        }
    }

    /**
     * @param  array{enabled: bool, color: string, widthPt: float, outer: bool, horizontal: bool, vertical: bool}  $border
     */
    private function applyTableBorderStyle(PrintLayoutFpdf $pdf, array $border): void
    {
        [$r, $g, $b] = $this->hexToRgb($border['color']);
        $pdf->SetDrawColor($r, $g, $b);
        $pdf->SetLineWidth(max(0.05, $this->ptToMm(max(0.25, $border['widthPt']))));
    }

    /**
     * @param  array{enabled: bool, color: string, widthPt: float, outer: bool, horizontal: bool, vertical: bool}  $border
     */
    private function tableCellBorderSides(array $border, int $rowIndex, int $colIndex, int $rowCount, int $colCount): string|int
    {
        if (! $border['enabled']) {
            return 0;
        }

        $sides = '';
        if (($rowIndex === 0 && $border['outer']) || ($rowIndex > 0 && $border['horizontal'])) {
            $sides .= 'T';
        }
        if (($colIndex === 0 && $border['outer']) || ($colIndex > 0 && $border['vertical'])) {
            $sides .= 'L';
        }
        if ($rowIndex === $rowCount - 1 && $border['outer']) {
            $sides .= 'B';
        }
        if ($colIndex === $colCount - 1 && $border['outer']) {
            $sides .= 'R';
        }

        return $sides !== '' ? $sides : 0;
    }

    private function applyFillColor(PrintLayoutFpdf $pdf, string $hex): void
    {
        [$r, $g, $b] = $this->hexToRgb($hex);
        $pdf->SetFillColor($r, $g, $b);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderImage(PrintLayoutFpdf $pdf, array $block): void
    {
        $src = $block['src'] ?? '';
        if (str_starts_with((string) $src, '{{')) {
            $src = $this->resolver->resolveString((string) $src, $this->data);
        }

        $this->applyBlockSpacingBefore($pdf, $block);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $widthMm = max(8, (float) ($block['widthMm'] ?? 40));
        $usable = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $align = $block['align'] ?? 'left';
        $x = match ($align) {
            'center' => $this->leftMarginMm + $indentLeft + max(0, ($usable - $widthMm) / 2),
            'right' => $this->leftMarginMm + $indentLeft + max(0, $usable - $widthMm),
            default => $this->leftMarginMm + $indentLeft,
        };
        $heightMm = max(10, $widthMm * 0.42);
        $y = $pdf->GetY();

        $bytes = $src !== '' ? $this->images->load((string) $src) : '';
        if ($bytes !== '') {
            $this->placeImageBytes($pdf, $bytes, $x, $y, $widthMm);
        } else {
            // Reserva o espaço do logo como no studio (evita cabeçalho “colapsado”).
            $pdf->SetDrawColor(203, 213, 225);
            $pdf->SetLineWidth(0.2);
            $pdf->SetFillColor(248, 250, 252);
            $pdf->RoundedRect($x, $y, $widthMm, $heightMm, 1, 'DF');
            $pdf->SetFont('Arial', '', 7);
            $pdf->SetTextColor(148, 163, 184);
            $pdf->SetXY($x, $y + max(2, ($heightMm - 3) / 2));
            $pdf->Cell($widthMm, 3, $this->encodeText('LOGO'), 0, 0, 'C');
            $pdf->SetLineWidth(0.2);
        }

        $pdf->SetY($y + $heightMm);
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderPagenum(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->applyBlockSpacingBefore($pdf, $block);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $width = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $format = (string) ($block['format'] ?? '{pagina} / {paginas}');
        $text = str_replace(
            ['{pagina}', '{paginas}'],
            [(string) $pdf->PageNo(), '{nb}'],
            $format,
        );
        $pdf->SetFont('Arial', '', 9);
        $pdf->SetTextColor(107, 114, 128);
        $pdf->SetX($this->leftMarginMm + $indentLeft);
        $pdf->MultiCell($width, 4, $this->encodeText($text), 0, $this->fpdfAlign($block['align'] ?? 'right'));
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderKv(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->applyBlockSpacingBefore($pdf, $block);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $width = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $label = (string) ($block['label'] ?? '');
        $value = $this->resolver->resolveString((string) ($block['value'] ?? ''), $this->data);
        $font = $this->mapFont(PrintLayoutStyleMap::normalizeFont(
            (string) ($block['fontFamily'] ?? $this->design['page']['defaultFontFamily'] ?? 'Arial'),
        ));
        $size = max(6, (float) ($block['fontSizePt'] ?? $this->design['page']['defaultFontSizePt'] ?? 10));
        $lineHeight = max(3.5, $this->ptToMm($size) * (float) ($block['lineHeight'] ?? 1.35));
        [$lr, $lg, $lb] = $this->hexToRgb((string) ($block['labelColor'] ?? '#6b7280'));
        [$vr, $vg, $vb] = $this->hexToRgb((string) ($block['valueColor'] ?? '#111827'));
        $valueStyle = ($block['valueBold'] ?? true) ? 'B' : '';

        $pdf->SetX($this->leftMarginMm + $indentLeft);
        $pdf->SetFont($font, '', $size);
        $pdf->SetTextColor($lr, $lg, $lb);
        $labelW = min($width * 0.45, $pdf->GetStringWidth($this->encodeText($label)) + 4);
        $pdf->Cell($labelW, $lineHeight, $this->encodeText($label), 0, 0, 'L');
        $pdf->SetFont($font, $valueStyle, $size);
        $pdf->SetTextColor($vr, $vg, $vb);
        $pdf->Cell($width - $labelW, $lineHeight, $this->encodeText($value), 0, 1, 'R');
        $this->applyBlockSpacingAfter($pdf, $block, 0);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderSignature(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->applyBlockSpacingBefore($pdf, $block, 32);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $usable = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $name = $this->resolver->resolveString((string) ($block['namePlaceholder'] ?? '{{parceiro.nome}}'), $this->data);
        $label = (string) ($block['label'] ?? 'Assinatura');
        $lineWidth = $usable * ((float) ($block['lineWidthPct'] ?? 66) / 100);
        $x = $this->leftMarginMm + $indentLeft + ($usable - $lineWidth) / 2;

        $pdf->SetDrawColor(17, 24, 39);
        $pdf->Line($x, $pdf->GetY(), $x + $lineWidth, $pdf->GetY());
        $pdf->Ln(2);
        $pdf->SetX($this->leftMarginMm + $indentLeft);
        $pdf->SetFont('Arial', '', 10);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->MultiCell($usable, 4, $this->encodeText($name), 0, 'C');
        $pdf->SetX($this->leftMarginMm + $indentLeft);
        $pdf->SetFont('Arial', '', 9);
        $pdf->SetTextColor(107, 114, 128);
        $pdf->MultiCell($usable, 4, $this->encodeText($label), 0, 'C');
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderQr(PrintLayoutFpdf $pdf, array $block): void
    {
        $content = $this->resolver->resolveString((string) ($block['content'] ?? ''), $this->data);
        if ($content === '') {
            $content = 'https://gestaohub.local/preview';
        }

        $this->applyBlockSpacingBefore($pdf, $block);
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $usable = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $png = $this->qrCodes->renderPng($content);
        $size = 28;
        $align = $block['align'] ?? 'left';
        $x = match ($align) {
            'center' => $this->leftMarginMm + $indentLeft + max(0, ($usable - $size) / 2),
            'right' => $this->leftMarginMm + $indentLeft + max(0, $usable - $size),
            default => $this->leftMarginMm + $indentLeft,
        };

        if ($png !== '') {
            $this->placePng($pdf, $png, $x, $pdf->GetY(), $size, $size);
            $pdf->Ln($size + 2);
        } else {
            $pdf->SetX($this->leftMarginMm + $indentLeft);
            $pdf->SetFont('Courier', '', 8);
            $pdf->MultiCell($usable, 4, $this->encodeText($content), 0, $this->fpdfAlign($align));
        }

        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderBarcode(PrintLayoutFpdf $pdf, array $block): void
    {
        $content = $this->resolver->resolveString((string) ($block['content'] ?? ''), $this->data);
        if ($content === '' || preg_match('/\{\{[^}]+\}\}/', $content)) {
            $content = '7891234567890';
        }

        $png = $this->barcodes->renderPng($content, 'auto', 2, 40);
        $w = min(80, $this->contentWidthMm);
        $h = 14;
        $align = $block['align'] ?? 'left';
        $x = match ($align) {
            'center' => $this->leftMarginMm + max(0, ($this->contentWidthMm - $w) / 2),
            'right' => $this->leftMarginMm + max(0, $this->contentWidthMm - $w),
            default => $this->leftMarginMm,
        };

        if ($png !== '') {
            $this->placePng($pdf, $png, $x, $pdf->GetY(), $w, $h);
            $pdf->Ln($h + 1);
        }

        $pdf->SetFont('Courier', '', 8);
        $pdf->MultiCell($this->contentWidthMm, 4, $this->encodeText($content), 0, $this->fpdfAlign($align));
        $pdf->Ln($this->ptToMm((float) ($block['spaceAfterPt'] ?? 8)));
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderDivider(PrintLayoutFpdf $pdf, array $block): void
    {
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 4));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 4));
        $widthPct = max(10, min(100, (float) ($block['widthPct'] ?? 100)));
        $lineW = $this->contentWidthMm * ($widthPct / 100);
        $x = $this->leftMarginMm + ($this->contentWidthMm - $lineW) / 2;
        [$r, $g, $b] = $this->hexToRgb((string) ($block['color'] ?? '#d1d5db'));

        if ($before > 0) {
            $pdf->Ln($before);
        }

        $pdf->SetDrawColor($r, $g, $b);
        $thickness = max(0.2, $this->ptToMm((float) ($block['thicknessPt'] ?? 1)));
        $y = $pdf->GetY();
        $pdf->SetLineWidth($thickness);

        if (($block['lineStyle'] ?? 'solid') === 'dashed') {
            $segment = max(0.8, min(2.5, $lineW / 24));
            $gap = $segment;
            $pos = $x;
            while ($pos < $x + $lineW - 0.1) {
                $end = min($pos + $segment, $x + $lineW);
                $pdf->Line($pos, $y, $end, $y);
                $pos = $end + $gap;
            }
        } else {
            $pdf->Line($x, $y, $x + $lineW, $y);
        }

        $pdf->SetLineWidth(0.2);

        if ($after > 0) {
            $pdf->Ln($after);
        }
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderBox(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->ensureSpaceForBlock($pdf, $block);
        $this->applyBlockSpacingBefore($pdf, $block);

        $pdf->withoutAutoPageBreak(function () use ($pdf, $block): void {
            $this->paintBox($pdf, $block);
        });
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function paintBox(PrintLayoutFpdf $pdf, array $block): void
    {
        $padding = PrintLayoutContainerStyle::normalizePadding(
            is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
        );
        $radius = (float) ($block['radiusMm'] ?? 0);
        $fill = PrintLayoutContainerStyle::solidFill($block);
        $border = PrintLayoutContainerStyle::normalizeBorder(
            is_array($block['border'] ?? null) ? $block['border'] : null,
        );
        $shadow = PrintLayoutContainerStyle::normalizeShadow(
            is_array($block['shadow'] ?? null) ? $block['shadow'] : null,
        );
        $accent = PrintLayoutContainerStyle::normalizeAccentBar(
            is_array($block['accentBar'] ?? null) ? $block['accentBar'] : null,
        );

        $startY = $pdf->GetY();
        $x = $this->leftMarginMm;
        $w = $this->contentWidthMm;
        $accentExtraV = $accent && in_array($accent['side'], ['top', 'bottom'], true) ? $accent['widthMm'] : 0;
        $accentSide = $accent && in_array($accent['side'], ['left', 'right'], true) ? $accent['widthMm'] : 0;

        $innerX = $x + $padding['leftMm'] + ($accent && $accent['side'] === 'left' ? $accent['widthMm'] : 0);
        $innerW = max(10, $w - $padding['leftMm'] - $padding['rightMm'] - $accentSide);

        $prevLeft = $this->leftMarginMm;
        $prevWidth = $this->contentWidthMm;
        $this->leftMarginMm = $innerX;
        $this->contentWidthMm = $innerW;
        $contentH = max(3, $this->measureBlocksHeight($pdf, $block['blocks'] ?? []));
        $this->leftMarginMm = $prevLeft;
        $this->contentWidthMm = $prevWidth;

        $boxH = $padding['topMm'] + $padding['bottomMm'] + $contentH + $accentExtraV;

        if ($shadow) {
            $this->paintSoftShadow(
                $pdf,
                $x,
                $startY,
                $w,
                $boxH,
                $radius,
                $shadow,
            );
        }

        if ($fill) {
            [$fr, $fg, $fb] = $this->hexToRgb($fill);
            $pdf->SetFillColor($fr, $fg, $fb);
        }

        if ($border['enabled']) {
            [$br, $bg, $bb] = $this->hexToRgb($border['color']);
            $pdf->SetDrawColor($br, $bg, $bb);
            $pdf->SetLineWidth(max(0.12, $this->ptToMm(max(0.5, $border['widthPt']))));
        }

        // Um único path fill+stroke evita canto “quadrado” entre fill e borda separados.
        if ($fill && $border['enabled']) {
            $pdf->RoundedRect($x, $startY, $w, $boxH, $radius, 'FD');
            $pdf->SetLineWidth(0.2);
        } elseif ($fill) {
            $pdf->RoundedRect($x, $startY, $w, $boxH, $radius, 'F');
        } elseif ($border['enabled']) {
            $pdf->RoundedRect($x, $startY, $w, $boxH, $radius, 'D');
            $pdf->SetLineWidth(0.2);
        }

        if ($accent) {
            [$ar, $ag, $ab] = $this->hexToRgb($accent['color']);
            $pdf->SetFillColor($ar, $ag, $ab);
            // Accent recortado ao radius (equivale a overflow:hidden + border-radius no HTML).
            $paintAccent = function () use ($pdf, $accent, $x, $startY, $w, $boxH): void {
                match ($accent['side']) {
                    'top' => $pdf->Rect($x, $startY, $w, $accent['widthMm'], 'F'),
                    'right' => $pdf->Rect($x + $w - $accent['widthMm'], $startY, $accent['widthMm'], $boxH, 'F'),
                    'bottom' => $pdf->Rect($x, $startY + $boxH - $accent['widthMm'], $w, $accent['widthMm'], 'F'),
                    default => $pdf->Rect($x, $startY, $accent['widthMm'], $boxH, 'F'),
                };
            };

            if ($radius > 0.01) {
                $pdf->clipToRoundedRect($x, $startY, $w, $boxH, $radius, $paintAccent);
            } else {
                $paintAccent();
            }
        }

        $this->leftMarginMm = $innerX;
        $this->contentWidthMm = $innerW;
        $pdf->SetY($startY + $padding['topMm'] + ($accent && $accent['side'] === 'top' ? $accent['widthMm'] : 0));
        $this->renderBlocks($pdf, $block['blocks'] ?? [], allowPageBreak: false);
        $this->leftMarginMm = $prevLeft;
        $this->contentWidthMm = $prevWidth;
        $pdf->SetY($startY + $boxH);
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderColumns(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->ensureSpaceForBlock($pdf, $block);
        $this->applyBlockSpacingBefore($pdf, $block);

        $pdf->withoutAutoPageBreak(function () use ($pdf, $block): void {
            $this->paintColumns($pdf, $block);
        });
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function paintColumns(PrintLayoutFpdf $pdf, array $block): void
    {
        $gap = (float) ($block['gapMm'] ?? 4);
        $cols = is_array($block['columns'] ?? null) ? $block['columns'] : [];
        $count = max(1, count($cols));
        $startY = $pdf->GetY();
        $totalGap = $gap * max(0, $count - 1);
        $available = max(20, $this->contentWidthMm - $totalGap);
        $prevLeft = $this->leftMarginMm;
        $prevWidth = $this->contentWidthMm;
        $maxBottom = $startY;
        $cursorX = $prevLeft;

        $pcts = [];
        $sumPct = 0.0;
        foreach ($cols as $col) {
            $pct = max(1, (float) ($col['widthPct'] ?? (100 / $count)));
            $pcts[] = $pct;
            $sumPct += $pct;
        }
        if ($sumPct <= 0) {
            $sumPct = 100;
        }

        foreach ($cols as $index => $col) {
            $colW = $available * ($pcts[$index] / $sumPct);
            $this->leftMarginMm = $cursorX;
            $this->contentWidthMm = max(10, $colW);
            $pdf->SetY($startY);
            $this->renderBlocks($pdf, $col['blocks'] ?? [], allowPageBreak: false);
            $maxBottom = max($maxBottom, $pdf->GetY());
            $cursorX += $colW + $gap;
        }

        $this->leftMarginMm = $prevLeft;
        $this->contentWidthMm = $prevWidth;
        $pdf->SetY($maxBottom);
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderBanner(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->ensureSpaceForBlock($pdf, $block);
        $this->applyBlockSpacingBefore($pdf, $block);

        $pdf->withoutAutoPageBreak(function () use ($pdf, $block): void {
            $this->paintBanner($pdf, $block);
        });
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function paintBanner(PrintLayoutFpdf $pdf, array $block): void
    {
        $padding = PrintLayoutContainerStyle::normalizePadding(
            is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
            4,
        );
        $radius = (float) ($block['radiusMm'] ?? 0);
        $fill = PrintLayoutContainerStyle::solidFill($block) ?? '#1e3a5f';
        $plain = $this->runsToPlainText($block['runs'] ?? []);
        $style = $this->dominantRunStyle($block['runs'] ?? []);
        if (($style['color'] ?? null) === null || ($style['color'] ?? '') === '') {
            $style['color'] = '#ffffff';
        }
        // Banner escuro: se a cor do run for preta padrão, force branco.
        if (in_array(strtolower((string) ($style['color'] ?? '')), ['#111827', '#000000', '#000', 'black'], true)) {
            $style['color'] = '#ffffff';
        }
        $lineH = max(4, $this->ptToMm((float) ($style['fontSizePt'] ?? 12)) * 1.35);
        $this->applyRunStyle($pdf, $style);
        $textWidth = $pdf->GetStringWidth($this->encodeText($plain));
        $innerW = max(10, $this->contentWidthMm - $padding['leftMm'] - $padding['rightMm']);
        $lines = max(1, (int) ceil($textWidth / max(1.0, $innerW * 0.95)));
        $lines = max($lines, substr_count($plain, "\n") + 1);
        $boxH = $padding['topMm'] + $padding['bottomMm'] + ($lines * $lineH);
        $x = $this->leftMarginMm;
        $y = $pdf->GetY();
        $w = $this->contentWidthMm;

        [$fr, $fg, $fb] = $this->hexToRgb($fill);
        $pdf->SetFillColor($fr, $fg, $fb);
        $pdf->RoundedRect($x, $y, $w, $boxH, $radius, 'F');

        $this->applyRunStyle($pdf, $style);
        $pdf->SetXY($x + $padding['leftMm'], $y + $padding['topMm']);
        $pdf->MultiCell(
            $innerW,
            $lineH,
            $this->encodeText($plain),
            0,
            $this->fpdfAlign($block['align'] ?? 'left'),
        );

        $pdf->SetY($y + $boxH);
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * Mede altura estimada dos blocos na largura atual (sem desenhar).
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    private function measureBlocksHeight(PrintLayoutFpdf $pdf, array $blocks): float
    {
        if ($blocks === []) {
            return 0;
        }

        $height = 0.0;
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $this->data)) {
                continue;
            }
            $height += $this->measureBlockHeight($pdf, $block);
        }

        return $height;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function measureBlockHeight(PrintLayoutFpdf $pdf, array $block): float
    {
        $type = $block['type'] ?? 'paragraph';
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? ($type === 'spacer' ? 0 : 8)));

        return match ($type) {
            'paragraph' => $before + $this->measureParagraphLinesHeight($pdf, $block) + $after,
            'banner' => $before + $this->measureBannerHeight($pdf, $block) + $after,
            'spacer' => (float) ($block['heightMm'] ?? 6),
            'divider' => $before + 4 + $after,
            'image' => $before + max(10, (float) ($block['widthMm'] ?? 30) * 0.42) + $after,
            'signature' => $before + 22 + $after,
            'qr', 'barcode' => $before + max(18, (float) ($block['sizeMm'] ?? 25)) + $after,
            'list' => $before + (5.5 * max(1, count($block['items'] ?? []))) + $after,
            'table' => $before + max(14, 7.2 * max(1, count($block['rows'] ?? []) + (($block['showHeader'] ?? true) !== false ? 1 : 0))) + $after,
            'kv' => $before + 6 + $after,
            'pagenum' => $before + 5 + $after,
            'customHtml' => $before + 10 + $after,
            'page_break', 'absolute' => 0,
            'box' => $this->measureBoxHeight($pdf, $block),
            'columns' => $this->measureColumnsHeight($pdf, $block),
            default => $before + 6 + $after,
        };
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function measureParagraphLinesHeight(PrintLayoutFpdf $pdf, array $block): float
    {
        $runs = PrintLayoutRunText::withSoftSpaces($block['runs'] ?? []);
        $plain = $this->runsToPlainText($runs, $block['align'] ?? 'left');
        $style = $this->dominantRunStyle($runs);
        $this->applyRunStyle($pdf, $style);
        $lineH = max(3.5, $this->ptToMm((float) ($style['fontSizePt'] ?? 11)) * (float) ($block['lineHeight'] ?? 1.15));
        $indentLeft = (float) ($block['indentLeftMm'] ?? 0);
        $indentRight = (float) ($block['indentRightMm'] ?? 0);
        $width = max(10, $this->contentWidthMm - $indentLeft - $indentRight);
        $encoded = $this->encodeText($plain !== '' ? $plain : ' ');
        $textWidth = $pdf->GetStringWidth($encoded);
        $lines = max(1, (int) ceil($textWidth / max(1.0, $width)));
        $lines = max($lines, substr_count($plain, "\n") + 1);

        return $lines * $lineH;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function measureBoxHeight(PrintLayoutFpdf $pdf, array $block): float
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

        $prevLeft = $this->leftMarginMm;
        $prevWidth = $this->contentWidthMm;
        $this->contentWidthMm = max(10, $this->contentWidthMm - $padding['leftMm'] - $padding['rightMm'] - $accentSide);
        $inner = $this->measureBlocksHeight($pdf, $block['blocks'] ?? []);
        $this->leftMarginMm = $prevLeft;
        $this->contentWidthMm = $prevWidth;

        return $before + $padding['topMm'] + $padding['bottomMm'] + $inner + $accentExtra + $after;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function measureColumnsHeight(PrintLayoutFpdf $pdf, array $block): float
    {
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? 0));
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? 8));
        $gap = (float) ($block['gapMm'] ?? 4);
        $cols = is_array($block['columns'] ?? null) ? $block['columns'] : [];
        $count = max(1, count($cols));
        $available = max(20, $this->contentWidthMm - ($gap * max(0, $count - 1)));
        $sumPct = 0.0;
        $pcts = [];
        foreach ($cols as $col) {
            $pct = max(1, (float) ($col['widthPct'] ?? (100 / $count)));
            $pcts[] = $pct;
            $sumPct += $pct;
        }
        if ($sumPct <= 0) {
            $sumPct = 100;
        }

        $prevWidth = $this->contentWidthMm;
        $maxH = 0.0;
        foreach ($cols as $index => $col) {
            $this->contentWidthMm = max(10, $available * ($pcts[$index] / $sumPct));
            $maxH = max($maxH, $this->measureBlocksHeight($pdf, $col['blocks'] ?? []));
        }
        $this->contentWidthMm = $prevWidth;

        return $before + $maxH + $after;
    }

    private function bodyBottomLimitMm(): float
    {
        return $this->dimensions['heightMm'] - $this->bottomMarginMm - $this->footerBandMm;
    }

    private function ensureSpaceForBlock(PrintLayoutFpdf $pdf, array $block): void
    {
        $blockHeight = $this->heights->estimate($block, $this->data, $this->contentWidthMm);

        if ($blockHeight <= 0.01) {
            return;
        }

        if ($pdf->GetY() + $blockHeight > $this->bodyBottomLimitMm() + 0.01) {
            $pdf->AddPage();
        }
    }

    /**
     * Aceita #hex ou rgba(...).
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function colorToRgb(string $color): array
    {
        $color = trim($color);
        if (preg_match('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', $color, $m) === 1) {
            return [(int) $m[1], (int) $m[2], (int) $m[3]];
        }

        return $this->hexToRgb($color);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderSpacer(PrintLayoutFpdf $pdf, array $block): void
    {
        $h = max(0.5, (float) ($block['heightMm'] ?? 6));
        $pdf->Ln($h);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderCustomHtml(PrintLayoutFpdf $pdf, array $block): void
    {
        $this->applyBlockSpacingBefore($pdf, $block);
        $html = PrintLayoutHtmlSanitizer::sanitize((string) ($block['html'] ?? ''));
        $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        $pdf->SetFont('Arial', '', 10);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->MultiCell($this->contentWidthMm, 4.5, $this->encodeText($text), 0, 'L');
        $this->applyBlockSpacingAfter($pdf, $block);
        $pdf->SetX($this->leftMarginMm);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function renderAbsoluteLayer(PrintLayoutFpdf $pdf, array $blocks): void
    {
        $savedX = $pdf->GetX();
        $savedY = $pdf->GetY();
        $prevLeft = $this->leftMarginMm;
        $prevWidth = $this->contentWidthMm;

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $this->data)) {
                continue;
            }

            $x = (float) ($block['xMm'] ?? 0);
            $y = (float) ($block['yMm'] ?? 0);
            $w = (float) ($block['widthMm'] ?? 40);
            $this->leftMarginMm = $x;
            $this->contentWidthMm = max(10, $w);
            $pdf->SetXY($x, $y);

            if (($block['type'] ?? null) === 'absolute') {
                $this->renderBlocks($pdf, $block['blocks'] ?? [], allowPageBreak: false);
            } else {
                $this->renderBlocks($pdf, [$block], allowPageBreak: false);
            }
        }

        $this->leftMarginMm = $prevLeft;
        $this->contentWidthMm = $prevWidth;
        $pdf->SetXY($savedX, $savedY);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function extractInlineAbsolutes(array $blocks): array
    {
        $found = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'absolute') {
                $found[] = $block;
            }

            if (isset($block['blocks']) && is_array($block['blocks'])) {
                $found = array_merge($found, $this->extractInlineAbsolutes($block['blocks']));
            }

            if (($block['type'] ?? null) === 'columns') {
                foreach ($block['columns'] ?? [] as $col) {
                    if (is_array($col)) {
                        $found = array_merge($found, $this->extractInlineAbsolutes($col['blocks'] ?? []));
                    }
                }
            }
        }

        return $found;
    }

    private function drawPageChrome(PrintLayoutFpdf $pdf): void
    {
        $page = $this->design['page'] ?? [];
        $fill = PrintLayoutContainerStyle::solidFill([
            'fill' => $page['background'] ?? null,
            'fillGradient' => $page['backgroundGradient'] ?? null,
        ]);

        if ($fill && strtolower($fill) !== '#ffffff' && strtolower($fill) !== '#fff') {
            [$r, $g, $b] = $this->hexToRgb($fill);
            $pdf->SetFillColor($r, $g, $b);
            $pdf->Rect(0, 0, $this->dimensions['widthMm'], $this->dimensions['heightMm'], 'F');
        }

        $headerBand = $page['headerBand'] ?? null;
        if (is_array($headerBand) && ! empty($headerBand['fill'])) {
            [$r, $g, $b] = $this->hexToRgb((string) $headerBand['fill']);
            $pdf->SetFillColor($r, $g, $b);
            $pdf->Rect(0, 0, $this->dimensions['widthMm'], (float) ($headerBand['heightMm'] ?? 8), 'F');
        }

        $footerBand = $page['footerBand'] ?? null;
        if (is_array($footerBand) && ! empty($footerBand['fill'])) {
            $h = (float) ($footerBand['heightMm'] ?? 8);
            [$r, $g, $b] = $this->hexToRgb((string) $footerBand['fill']);
            $pdf->SetFillColor($r, $g, $b);
            $pdf->Rect(0, $this->dimensions['heightMm'] - $h, $this->dimensions['widthMm'], $h, 'F');
        }

        $wm = $page['watermark'] ?? null;
        if (is_array($wm) && ! empty($wm['text'])) {
            [$r, $g, $b] = $this->hexToRgb((string) ($wm['color'] ?? '#9ca3af'));
            $pdf->SetTextColor($r, $g, $b);
            $pdf->SetFont('Arial', 'B', 48);
            $pdf->SetXY(20, $this->dimensions['heightMm'] / 2);
            $pdf->Cell($this->dimensions['widthMm'] - 40, 10, $this->encodeText((string) $wm['text']), 0, 0, 'C');
            $pdf->SetTextColor(17, 24, 39);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return list<float>
     */
    private function columnWidthsMm(array $columns, float $tableWidth): array
    {
        $pcts = [];
        $sum = 0.0;
        foreach ($columns as $col) {
            $pct = (float) ($col['widthPct'] ?? 0);
            $pcts[] = $pct;
            $sum += $pct;
        }

        if ($sum <= 0) {
            $equal = $tableWidth / count($columns);

            return array_fill(0, count($columns), $equal);
        }

        return array_map(fn (float $pct) => $tableWidth * ($pct / $sum), $pcts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function expandDataSource(string $source): array
    {
        $key = match ($source) {
            'items' => 'items',
            'settlements' => 'settlements',
            'fiscal_items' => 'fiscal_items',
            'titles' => 'titles',
            default => $source,
        };

        $rows = $this->data[$key] ?? [];

        return is_array($rows) ? $rows : [];
    }

    private function cellToPlainText(mixed $cell, string $format): string
    {
        if (! is_array($cell)) {
            return $this->formatValue($cell, $format);
        }

        if (isset($cell['runs']) && is_array($cell['runs'])) {
            $plain = $this->runsToPlainText($cell['runs']);

            return $plain !== '' ? $plain : '—';
        }

        return $this->formatValue($cell['text'] ?? null, $format);
    }

    private function formatValue(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($format) {
            'money' => is_numeric($value)
                ? 'R$ '.number_format((float) $value, 2, ',', '.')
                : (string) $value,
            'date' => (string) $value,
            'qty' => is_numeric($value)
                ? rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',')
                : (string) $value,
            'percent' => is_numeric($value)
                ? number_format((float) $value, 2, ',', '.').'%'
                : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     */
    private function runsToPlainText(array $runs, string $align = 'left'): string
    {
        $parts = [];
        foreach (PrintLayoutRunText::withSoftSpaces($runs) as $run) {
            if (($run['type'] ?? null) === 'placeholder') {
                $parts[] = $this->resolver->resolve((string) ($run['path'] ?? ''), $this->data);

                continue;
            }
            $text = (string) ($run['text'] ?? '');
            if ($align === 'justify') {
                $text = $this->normalizeSoftLineBreaks($text);
            }
            $parts[] = $text;
        }

        return PrintLayoutRunText::join($parts);
    }

    /**
     * Escreve runs com estilos individuais em uma linha (quando cabe na largura).
     *
     * @param  list<array<string, mixed>>  $runs
     */
    private function writeStyledRunsLine(
        PrintLayoutFpdf $pdf,
        array $runs,
        float $startX,
        float $usableWidth,
        string $align,
        float $lineHeight,
    ): bool {
        if ($runs === []) {
            return false;
        }

        $resolved = [];
        $totalW = 0.0;
        $prevStyle = $this->dominantRunStyle($runs);

        foreach ($runs as $run) {
            if (($run['type'] ?? null) === 'placeholder') {
                $text = $this->resolver->resolve((string) ($run['path'] ?? ''), $this->data);
                $style = $prevStyle;
            } else {
                $text = (string) ($run['text'] ?? '');
                $style = $run;
                $prevStyle = $run;
            }

            if ($text === '') {
                continue;
            }

            $this->applyRunStyle($pdf, $style);
            $w = $pdf->GetStringWidth($this->encodeText($text));
            $resolved[] = ['text' => $text, 'style' => $style, 'width' => $w];
            $totalW += $w;
        }

        if ($resolved === [] || $totalW > $usableWidth * 1.02) {
            return false;
        }

        $x = match ($align) {
            'center' => $startX + max(0, ($usableWidth - $totalW) / 2),
            'right' => $startX + max(0, $usableWidth - $totalW),
            default => $startX,
        };

        $y = $pdf->GetY();
        foreach ($resolved as $chunk) {
            $this->applyRunStyle($pdf, $chunk['style']);
            $pdf->SetXY($x, $y);
            $pdf->Cell($chunk['width'], $lineHeight, $this->encodeText($chunk['text']), 0, 0, 'L');
            $x += $chunk['width'];
        }

        $pdf->SetY($y + $lineHeight);

        return true;
    }

    /**
     * @param  array{enabled: bool, color: string, blurMm: float, offsetXMm: float, offsetYMm: float}  $shadow
     */
    private function paintSoftShadow(
        PrintLayoutFpdf $pdf,
        float $x,
        float $y,
        float $w,
        float $h,
        float $radius,
        array $shadow,
    ): void {
        [$sr, $sg, $sb] = $this->colorToRgb($shadow['color'] ?? 'rgba(15, 23, 42, 0.12)');
        $blur = max(0.3, (float) ($shadow['blurMm'] ?? 1.2));
        $ox = (float) ($shadow['offsetXMm'] ?? 0.2);
        $oy = (float) ($shadow['offsetYMm'] ?? 0.5);

        // Camadas leves (FPDF não tem blur real) — aproxima box-shadow CSS suave.
        $layers = [
            ['spread' => $blur * 1.0, 'alpha' => 0.055, 'dx' => $ox * 0.35, 'dy' => $oy * 0.35],
            ['spread' => $blur * 0.55, 'alpha' => 0.09, 'dx' => $ox * 0.65, 'dy' => $oy * 0.65],
            ['spread' => $blur * 0.2, 'alpha' => 0.13, 'dx' => $ox, 'dy' => $oy],
        ];

        foreach ($layers as $layer) {
            $spread = (float) $layer['spread'];
            $alpha = (float) $layer['alpha'];
            $pdf->SetFillColor(
                (int) round(255 - ((255 - $sr) * $alpha)),
                (int) round(255 - ((255 - $sg) * $alpha)),
                (int) round(255 - ((255 - $sb) * $alpha)),
            );
            $pdf->RoundedRect(
                $x + (float) $layer['dx'] - $spread * 0.15,
                $y + (float) $layer['dy'] - $spread * 0.05,
                $w + $spread * 0.35,
                $h + $spread * 0.45,
                max(0, $radius + $spread * 0.1),
                'F',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function measureBannerHeight(PrintLayoutFpdf $pdf, array $block): float
    {
        $padding = PrintLayoutContainerStyle::normalizePadding(
            is_array($block['paddingMm'] ?? null) ? $block['paddingMm'] : null,
            4,
        );
        $plain = $this->runsToPlainText($block['runs'] ?? []);
        $style = $this->dominantRunStyle($block['runs'] ?? []);
        $this->applyRunStyle($pdf, $style);
        $lineH = max(4, $this->ptToMm((float) ($style['fontSizePt'] ?? 12)) * 1.35);
        $innerW = max(10, $this->contentWidthMm - $padding['leftMm'] - $padding['rightMm']);
        $textWidth = $pdf->GetStringWidth($this->encodeText($plain !== '' ? $plain : ' '));
        $lines = max(1, (int) ceil($textWidth / max(1.0, $innerW * 0.95)));
        $lines = max($lines, substr_count($plain, "\n") + 1);

        return $padding['topMm'] + $padding['bottomMm'] + ($lines * $lineH);
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     * @return array<string, mixed>
     */
    private function dominantRunStyle(array $runs): array
    {
        foreach ($runs as $run) {
            if (($run['type'] ?? null) !== 'placeholder') {
                return array_merge($this->defaultRunStyle(), $run);
            }
        }

        return $this->defaultRunStyle();
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultRunStyle(): array
    {
        $page = $this->design['page'] ?? [];

        return [
            'fontFamily' => $page['defaultFontFamily'] ?? 'Arial',
            'fontSizePt' => (float) ($page['defaultFontSizePt'] ?? 11),
            'bold' => false,
            'italic' => false,
            'underline' => false,
            'color' => $page['defaultColor'] ?? '#111827',
        ];
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function applyRunStyle(PrintLayoutFpdf $pdf, array $run): void
    {
        $family = $this->mapFont(PrintLayoutStyleMap::normalizeFont($run['fontFamily'] ?? 'Arial'));
        $style = '';
        if ($run['bold'] ?? false) {
            $style .= 'B';
        }
        if ($run['italic'] ?? false) {
            $style .= 'I';
        }
        if ($run['underline'] ?? false) {
            $style .= 'U';
        }
        $size = max(6, (float) ($run['fontSizePt'] ?? 11));
        $pdf->SetFont($family, $style, $size);
        [$r, $g, $b] = $this->hexToRgb((string) ($run['color'] ?? '#111827'));
        $pdf->SetTextColor($r, $g, $b);
    }

    private function mapFont(string $font): string
    {
        return match ($font) {
            'Times New Roman', 'Georgia' => 'Times',
            'Courier New' => 'Courier',
            default => 'Arial',
        };
    }

    private function applyColumnCellStyle(PrintLayoutFpdf $pdf, array $col): void
    {
        $style = is_array($col['cellStyle'] ?? null) ? $col['cellStyle'] : [];
        $font = $this->mapFont((string) ($style['fontFamily'] ?? 'Arial'));
        $size = (float) ($style['fontSizePt'] ?? 9);
        $bold = ($style['bold'] ?? false) ? 'B' : '';
        $italic = ($style['italic'] ?? false) ? 'I' : '';
        $pdf->SetFont($font, $bold.$italic, max(6, $size));
        if (! empty($style['color']) && is_string($style['color'])) {
            [$r, $g, $b] = $this->hexToRgb($style['color']);
            $pdf->SetTextColor($r, $g, $b);
        } else {
            $pdf->SetTextColor(17, 24, 39);
        }
    }

    private function fpdfAlign(string $align): string
    {
        return match ($align) {
            'center' => 'C',
            'right' => 'R',
            'justify' => 'J',
            default => 'L',
        };
    }

    private function normalizeVerticalAlign(mixed $value, string $fallback = 'top'): string
    {
        $raw = strtolower(trim((string) ($value ?? $fallback)));

        return match ($raw) {
            'center', 'middle' => 'middle',
            'bottom' => 'bottom',
            default => 'top',
        };
    }

    private function writeTableCell(
        PrintLayoutFpdf $pdf,
        float $width,
        float $height,
        string $text,
        string|int $border,
        string $align,
        bool $fill,
        string $verticalAlign = 'top',
        ?array $padding = null,
    ): void {
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $padding ??= $this->defaultTableCellPadding();
        $encoded = $this->encodeText($text);

        $pdf->Cell($width, $height, '', $border, 0, 'L', $fill);

        $innerW = max(1, $width - $padding['leftMm'] - $padding['rightMm']);
        $lineHeight = max(3.0, $pdf->fontSizePt() * 0.352778 * 1.15);
        $needsMulti = str_contains($text, "\n") || $pdf->GetStringWidth($encoded) > $innerW;

        if ($needsMulti) {
            $pdf->SetXY($x + $padding['leftMm'], $y + $padding['topMm']);
            $pdf->MultiCell($innerW, $lineHeight, $encoded, 0, $align);
            $pdf->SetXY($x + $width, $y);

            return;
        }

        $offsetY = match ($verticalAlign) {
            'middle' => max($padding['topMm'], ($height - $lineHeight) / 2),
            'bottom' => max($padding['topMm'], $height - $padding['bottomMm'] - $lineHeight),
            default => $padding['topMm'],
        };

        $pdf->SetXY($x + $padding['leftMm'], $y + $offsetY);
        $pdf->Cell($innerW, $lineHeight, $encoded, 0, 0, $align, false);
        $pdf->SetXY($x + $width, $y);
    }

    /**
     * @param  array<string, mixed>  $col
     * @param  array{topMm: float, rightMm: float, bottomMm: float, leftMm: float}  $padding
     */
    private function estimateCellHeight(
        PrintLayoutFpdf $pdf,
        string $text,
        float $cellWidth,
        array $col,
        array $padding,
    ): float {
        $this->applyColumnCellStyle($pdf, $col);
        $innerW = max(1, $cellWidth - $padding['leftMm'] - $padding['rightMm']);
        $lineHeight = max(3.0, $pdf->fontSizePt() * 0.352778 * 1.35);
        $lineCount = 0;

        foreach (explode("\n", $text) as $segment) {
            $segment = $segment !== '' ? $segment : ' ';
            $segmentWidth = $pdf->GetStringWidth($this->encodeText($segment));
            $lineCount += max(1, (int) ceil($segmentWidth / max(1.0, $innerW)));
        }

        return $padding['topMm'] + $padding['bottomMm'] + ($lineCount * $lineHeight);
    }

    /**
     * @return array{topMm: float, rightMm: float, bottomMm: float, leftMm: float}
     */
    private function defaultTableCellPadding(): array
    {
        return [
            'topMm' => 1.5,
            'rightMm' => 2.0,
            'bottomMm' => 1.5,
            'leftMm' => 2.0,
        ];
    }

    /**
     * @param  array{topMm: float, rightMm: float, bottomMm: float, leftMm: float}  $padding
     */
    private function tableRowHeightMm(float $fontSizePt, array $padding): float
    {
        $lineH = max(3.2, $fontSizePt * 0.352778 * 1.2);

        return max(6.5, $padding['topMm'] + $padding['bottomMm'] + $lineH);
    }

    private function normalizeSoftLineBreaks(string $text): string
    {
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/(?<=\S)\n(?=\S)/', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
        $text = preg_replace('/\n[ \t]+/', "\n", $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;

        return $text;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{enabled: bool, color: string, widthPt: float, outer: bool, horizontal: bool, vertical: bool}
     */
    private function normalizeTableBorder(array $block): array
    {
        $border = is_array($block['border'] ?? null) ? $block['border'] : [];
        $legacyEnabled = ($block['borders'] ?? true) !== false;

        return [
            'enabled' => (bool) ($border['enabled'] ?? $legacyEnabled),
            'color' => (string) ($border['color'] ?? '#d7dee8'),
            'widthPt' => (float) ($border['widthPt'] ?? 0.75),
            'outer' => ($border['outer'] ?? true) !== false,
            'horizontal' => ($border['horizontal'] ?? true) !== false,
            'vertical' => ($border['vertical'] ?? true) !== false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function estimateRegionHeight(array $blocks): float
    {
        if ($blocks === []) {
            return 0;
        }

        $height = 0.0;
        foreach ($blocks as $block) {
            $height += match ($block['type'] ?? 'paragraph') {
                'image' => max(12, (float) ($block['widthMm'] ?? 30) * 0.4),
                'signature' => 22,
                'table' => 14,
                'qr', 'barcode' => 18,
                'divider' => 4,
                'list' => 6 * max(1, count($block['items'] ?? [])),
                'box' => 8 + $this->estimateRegionHeight($block['blocks'] ?? []),
                'columns' => max(array_map(
                    fn ($col) => is_array($col) ? $this->estimateRegionHeight($col['blocks'] ?? []) : 0,
                    $block['columns'] ?? [],
                ) ?: [6]),
                'banner' => 12,
                'spacer' => (float) ($block['heightMm'] ?? 6),
                'customHtml' => 10,
                'absolute' => 0,
                default => 6,
            };
        }

        return max(8, $height);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array{widthMm: float, heightMm: float, orientation: string}
     */
    private function effectivePageDimensions(array $page): array
    {
        $width = (float) $page['widthMm'];
        $height = (float) $page['heightMm'];
        $landscape = ($page['orientation'] ?? 'portrait') === 'landscape';

        return [
            'widthMm' => $landscape ? $height : $width,
            'heightMm' => $landscape ? $width : $height,
            'orientation' => $landscape ? 'landscape' : 'portrait',
        ];
    }

    private function placePng(PrintLayoutFpdf $pdf, string $png, float $x, float $y, float $w, float $h): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gestaohub-print-');
        if ($path === false) {
            return;
        }

        $file = $path.'.png';

        try {
            file_put_contents($file, $png);
            $pdf->Image($file, $x, $y, $w, $h);
        } finally {
            @unlink($file);
            @unlink($path);
        }
    }

    private function placeImageBytes(PrintLayoutFpdf $pdf, string $bytes, float $x, float $y, float $w): void
    {
        $info = @getimagesizefromstring($bytes);
        $ext = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($ext === null) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'gestaohub-print-');
        if ($path === false) {
            return;
        }

        $file = $path.'.'.$ext;

        try {
            file_put_contents($file, $bytes);
            $h = 0;
            if (is_array($info) && ($info[0] ?? 0) > 0) {
                $h = $w * ((float) $info[1] / (float) $info[0]);
            }
            $pdf->Image($file, $x, $y, $w, $h > 0 ? $h : 0);
        } finally {
            @unlink($file);
            @unlink($path);
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (strlen($hex) !== 6) {
            return [17, 24, 39];
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    private function applyBlockSpacingBefore(PrintLayoutFpdf $pdf, array $block, float $defaultBefore = 0): void
    {
        $before = $this->ptToMm((float) ($block['spaceBeforePt'] ?? $defaultBefore));
        if ($before > 0) {
            $pdf->Ln($before);
        }
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function applyBlockSpacingAfter(PrintLayoutFpdf $pdf, array $block, float $defaultAfter = 8): void
    {
        $after = $this->ptToMm((float) ($block['spaceAfterPt'] ?? $defaultAfter));
        if ($after > 0) {
            $pdf->Ln($after);
        }
    }

    private function ptToMm(float $pt): float
    {
        return $pt * 0.352778;
    }

    private function encodeText(string $text): string
    {
        $encoded = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);

        return $encoded !== false ? $encoded : $text;
    }
}
