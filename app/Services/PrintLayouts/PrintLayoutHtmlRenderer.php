<?php

namespace App\Services\PrintLayouts;

use App\Models\PrintLayout;
use App\Services\ProductLabels\ProductLabelBarcodeRenderer;
use App\Services\ProductLabels\ProductLabelQrCodeRenderer;
use App\Support\PrintLayouts\PrintLayoutContainerStyle;
use App\Support\PrintLayouts\PrintLayoutHtmlSanitizer;
use App\Support\PrintLayouts\PrintLayoutRunText;
use App\Support\PrintLayouts\PrintLayoutStyleMap;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

class PrintLayoutHtmlRenderer
{
    public function __construct(
        private readonly PrintLayoutPlaceholderResolver $resolver,
        private readonly ProductLabelQrCodeRenderer $qrCodes,
        private readonly ProductLabelBarcodeRenderer $barcodes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function view(PrintLayout $layout, array $data, bool $showPrintButton = true): View
    {
        $design = $layout->normalizedDesign();
        $pdfRenderer = app(PrintLayoutPdfRenderer::class);
        $pagination = $pdfRenderer->paginationPlan($design, $data);
        $html = $this->renderDocument($design, $data);

        return view('prints.render', [
            'html' => new HtmlString($html),
            'title' => $this->resolver->resolveString('{{documento.numero}}', $data) ?: $layout->name,
            'showPrintButton' => $showPrintButton,
            'page' => $design['page'],
            'pagination' => $pagination,
            'clientPaginate' => true,
            'previewCss' => $this->paginatedPageCss($pagination['layout'], $design['page']).$this->previewStackCss(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $data
     */
    public function renderDocument(array $design, array $data): string
    {
        $page = $design['page'];
        $dimensions = $this->effectivePageDimensions($page);
        $margin = $page['margin'];

        $headerHtml = $this->renderRegionBlocks(
            $this->resolveRegionBlocks($design['header'], $page, 1, 1),
            $data,
        );
        $footerHtml = $this->renderRegionBlocks(
            $this->resolveRegionBlocks($design['footer'], $page, 1, 1),
            $data,
        );
        $bodyHtml = $this->renderBlocks($design['body']['blocks'] ?? [], $data, wrapBlocks: true);
        $absolutesHtml = $this->renderAbsolutes(
            array_merge($design['absolutes'] ?? [], $this->extractInlineAbsolutes($design['body']['blocks'] ?? [])),
            $data,
        );
        $bandsHtml = $this->renderPageBands($page);
        $watermarkHtml = $this->renderWatermark($page);

        $css = $this->baseCss($dimensions, $margin, $page);

        return <<<HTML
<div class="print-doc">
<style>{$css}</style>
{$bandsHtml}
{$watermarkHtml}
<div class="print-page-flow">
<div class="print-header">{$headerHtml}</div>
<div class="print-body">{$bodyHtml}</div>
<div class="print-footer print-footer--screen">{$footerHtml}</div>
</div>
{$absolutesHtml}
</div>
HTML;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<string, mixed>  $data
     * @param  array{
     *     totalPages: int,
     *     pages: list<array{pageNumber: int, breakBeforeBlockIndex: int, bodyWindowMm: float, showHeader: bool}>
     * }  $pagination
     */
    public function renderPaginatedDocument(array $design, array $data, array $pagination): string
    {
        $page = $design['page'];
        $visibleBlocks = $this->visibleBlocks($design['body']['blocks'] ?? [], $data);
        $totalPages = $pagination['totalPages'];
        $pages = $pagination['pages'];
        $layout = $pagination['layout'];
        $css = $this->paginatedPageCss($layout, $page).$this->previewStackCss();
        $absolutes = array_merge(
            $design['absolutes'] ?? [],
            $this->extractInlineAbsolutes($design['body']['blocks'] ?? []),
        );
        $bandsHtml = $this->renderPageBands($page);
        $watermarkHtml = $this->renderWatermark($page);
        $sheetsHtml = '';

        foreach ($pages as $index => $pageSpec) {
            $pageNumber = (int) $pageSpec['pageNumber'];
            $from = (int) $pageSpec['breakBeforeBlockIndex'];
            $nextFrom = isset($pages[$index + 1])
                ? (int) $pages[$index + 1]['breakBeforeBlockIndex']
                : count($visibleBlocks);
            $pageBlocks = array_slice($visibleBlocks, $from, max(0, $nextFrom - $from));
            $showHeader = (bool) ($pageSpec['showHeader'] ?? true);
            $bodyWindowMm = (float) ($pageSpec['bodyWindowMm'] ?? 20);
            $pageData = array_merge($data, [
                '__printPage' => ['current' => $pageNumber, 'total' => $totalPages],
            ]);

            $headerHtml = $showHeader
                ? $this->renderRegionBlocks(
                    $this->resolveRegionBlocks($design['header'], $page, $pageNumber, $totalPages),
                    $pageData,
                )
                : '';
            $bodyHtml = $this->renderBlocks($pageBlocks, $pageData);
            $footerHtml = $this->renderRegionBlocks(
                $this->resolveRegionBlocks($design['footer'], $page, $pageNumber, $totalPages),
                $pageData,
            );
            $absolutesHtml = $pageNumber === 1 ? $this->renderAbsolutes($absolutes, $pageData) : '';
            $headerBandMm = (float) $layout['headerBandMm'];
            $footerBandMm = (float) $layout['footerBandMm'];
            $headerSlot = $showHeader
                ? '<div class="print-header-slot" style="height:'.$headerBandMm.'mm"><div class="print-header">'.$headerHtml.'</div></div>'
                : '';
            $bodySlot = '<div class="print-body-slot" style="height:'.$bodyWindowMm.'mm"><div class="print-body">'.$bodyHtml.'</div></div>';
            $footerSlot = '<div class="print-footer-slot" style="height:'.$footerBandMm.'mm"><div class="print-footer">'.$footerHtml.'</div></div>';

            $sheetsHtml .= <<<HTML
<div class="print-doc">
{$bandsHtml}
{$watermarkHtml}
<div class="print-page-flow">
{$headerSlot}
{$bodySlot}
{$footerSlot}
</div>
{$absolutesHtml}
</div>
HTML;
        }

        return <<<HTML
<div class="print-preview-stack">
<style>{$css}</style>
{$sheetsHtml}
</div>
HTML;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function visibleBlocks(array $blocks, array $data): array
    {
        $visible = [];

        foreach ($blocks as $block) {
            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $data)) {
                continue;
            }

            $visible[] = $block;
        }

        return $visible;
    }

    private function previewStackCss(): string
    {
        return <<<'CSS'

.print-preview-stack { display: flex; flex-direction: column; gap: 24px; width: 100%; }
.print-preview-stack > .print-doc { box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08); }
@media print {
  .print-preview-stack { gap: 0 !important; }
  .print-preview-stack > .print-doc { box-shadow: none !important; break-after: page; page-break-after: always; }
  .print-preview-stack > .print-doc:last-child { break-after: auto; page-break-after: auto; }
}
CSS;
    }

    /**
     * CSS com faixas fixas em mm — espelha reservas de header/body/footer do PDF.
     *
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $page
     */
    private function paginatedPageCss(array $layout, array $page): string
    {
        $width = (float) $layout['pageWidthMm'];
        $height = (float) $layout['pageHeightMm'];
        $top = (float) $layout['marginTopMm'];
        $right = (float) $layout['marginRightMm'];
        $bottom = (float) $layout['marginBottomMm'];
        $left = (float) $layout['marginLeftMm'];
        $headerDist = (float) $layout['headerDistanceMm'];
        $footerDist = (float) $layout['footerDistanceMm'];
        $bg = '#ffffff';
        $gradient = PrintLayoutContainerStyle::normalizeGradient(
            is_array($page['backgroundGradient'] ?? null) ? $page['backgroundGradient'] : null,
        );

        if ($gradient) {
            $bg = sprintf(
                'linear-gradient(%sdeg, %s, %s)',
                $gradient['angle'],
                $gradient['from'],
                $gradient['to'],
            );
        } elseif (! empty($page['background'])) {
            $bg = (string) $page['background'];
        }

        $typography = $this->pageTypography($page);

        return <<<CSS
.print-preview-stack > .print-doc { font-family: {$typography['fontStack']}; color: {$typography['color']}; font-size: {$typography['fontSizePt']}pt; line-height: {$typography['lineHeight']}; width: {$width}mm; height: {$height}mm; box-sizing: border-box; padding: {$top}mm {$right}mm {$bottom}mm {$left}mm; margin: 0 auto; background: {$bg}; display: flex; flex-direction: column; position: relative; overflow: hidden; }
.print-preview-stack > .print-doc .print-page-flow { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; overflow: hidden; position: relative; z-index: 1; }
.print-preview-stack > .print-doc .print-header-slot,
.print-preview-stack > .print-doc .print-body-slot,
.print-preview-stack > .print-doc .print-footer-slot { flex-shrink: 0; box-sizing: border-box; }
.print-preview-stack > .print-doc .print-header-slot,
.print-preview-stack > .print-doc .print-footer-slot { overflow: visible; }
.print-preview-stack > .print-doc .print-body-slot { overflow: hidden; }
.print-preview-stack > .print-doc .print-header { height: 100%; box-sizing: border-box; padding-bottom: {$headerDist}mm; overflow: visible; }
.print-preview-stack > .print-doc .print-body { height: 100%; box-sizing: border-box; overflow: hidden; }
.print-preview-stack > .print-doc .print-footer { height: 100%; box-sizing: border-box; padding-top: {$footerDist}mm; overflow: hidden; }
.print-preview-stack > .print-doc .page-break { page-break-after: always; break-after: page; height: 0; }
.print-preview-stack .pl-body-block { display: flow-root; width: 100%; box-sizing: border-box; }
.print-preview-stack .pl-column { display: flow-root; min-width: 0; }
.print-preview-stack .pl-box > *:last-child,
.print-preview-stack .pl-column > *:last-child { padding-bottom: 0 !important; }
{$this->printTypographyResetCss()}
CSS;
    }

    private function printTypographyResetCss(): string
    {
        return <<<'CSS'

.print-doc p, .print-preview-stack p { margin: 0; }
.print-doc ul, .print-doc ol, .print-preview-stack ul, .print-preview-stack ol { margin: 0; padding: 0; }
.print-doc li, .print-preview-stack li { margin: 0; }
.print-doc table, .print-preview-stack table { margin: 0; border-spacing: 0; }
.print-doc th, .print-doc td, .print-preview-stack th, .print-preview-stack td { margin: 0; }
CSS;
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array{fontStack: string, fontSizePt: float, lineHeight: float, color: string}
     */
    private function pageTypography(array $page): array
    {
        $fontFamily = PrintLayoutStyleMap::normalizeFont($page['defaultFontFamily'] ?? 'Arial');

        return [
            'fontStack' => $this->fontStack($fontFamily),
            'fontSizePt' => (float) ($page['defaultFontSizePt'] ?? 11),
            'lineHeight' => (float) ($page['defaultLineHeight'] ?? 1.15),
            'color' => (string) ($page['defaultColor'] ?? '#111827'),
        ];
    }

    private function fontStack(string $fontFamily): string
    {
        return $fontFamily === 'Courier New'
            ? "'Courier New', Courier, monospace"
            : "'{$fontFamily}', sans-serif";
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

    private function tableRowHeightMm(float $fontSizePt, ?array $padding = null): float
    {
        $padding ??= $this->defaultTableCellPadding();
        $lineH = max(3.2, $fontSizePt * 0.352778 * 1.2);

        return max(6.5, $padding['topMm'] + $padding['bottomMm'] + $lineH);
    }

    /**
     * @param  array<string, mixed>  $region
     * @return list<array<string, mixed>>
     */
    private function resolveRegionBlocks(array $region, array $page, int $pageNumber, int $totalPages): array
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
     * @param  array<string, mixed>  $data
     */
    private function renderRegionBlocks(array $blocks, array $data): string
    {
        return $this->renderBlocks($blocks, $data);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $data
     */
    private function renderBlocks(array $blocks, array $data, bool $wrapBlocks = false): string
    {
        $html = '';
        $blockIndex = 0;

        foreach ($blocks as $block) {
            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $data)) {
                continue;
            }

            $chunk = match ($block['type'] ?? 'paragraph') {
                'paragraph' => $this->renderParagraph($block, $data),
                'list' => $this->renderList($block, $data),
                'table' => $this->renderTable($block, $data),
                'image' => $this->renderImage($block, $data),
                'page_break' => '<div class="page-break"></div>',
                'pagenum' => $this->renderPagenum($block, $data),
                'kv' => $this->renderKv($block, $data),
                'signature' => $this->renderSignature($block, $data),
                'qr' => $this->renderQr($block, $data),
                'barcode' => $this->renderBarcode($block, $data),
                'divider' => $this->renderDivider($block),
                'box' => $this->renderBox($block, $data),
                'columns' => $this->renderColumns($block, $data),
                'banner' => $this->renderBanner($block, $data),
                'spacer' => $this->renderSpacer($block),
                'absolute' => '',
                'customHtml' => $this->renderCustomHtml($block),
                default => '',
            };

            if ($chunk !== '') {
                if ($wrapBlocks) {
                    $html .= '<div class="pl-body-block" data-block-index="'.$blockIndex.'">'.$chunk.'</div>';
                } else {
                    $html .= $chunk;
                }
            }

            $blockIndex++;
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderParagraph(array $block, array $data): string
    {
        $align = e($block['align'] ?? 'left');
        $justifyExtra = ($block['align'] ?? 'left') === 'justify' ? 'text-justify:inter-word;' : '';
        $style = sprintf(
            'margin:0;text-align:%s;%spadding-top:%spt;padding-bottom:%spt;line-height:%s;padding-left:%smm;padding-right:%smm;text-indent:%smm;width:100%%;box-sizing:border-box;',
            $align,
            $justifyExtra,
            $block['spaceBeforePt'] ?? 0,
            $block['spaceAfterPt'] ?? 8,
            $block['lineHeight'] ?? 1.15,
            $block['indentLeftMm'] ?? 0,
            $block['indentRightMm'] ?? 0,
            $block['indentFirstMm'] ?? 0,
        );

        $runsHtml = '';
        foreach (PrintLayoutRunText::withSoftSpaces($block['runs'] ?? []) as $run) {
            if (($run['type'] ?? null) === 'placeholder') {
                $runsHtml .= e($this->resolver->resolve($run['path'] ?? '', $data));

                continue;
            }

            $fontFamily = PrintLayoutStyleMap::normalizeFont($run['fontFamily'] ?? 'Arial');
            $runStyle = sprintf(
                'font-family:%s;font-size:%spt;font-weight:%s;font-style:%s;text-decoration:%s;color:%s;background:%s;',
                $this->fontStack($fontFamily),
                $run['fontSizePt'] ?? 11,
                ($run['bold'] ?? false) ? '700' : '400',
                ($run['italic'] ?? false) ? 'italic' : 'normal',
                ($run['underline'] ?? false) ? 'underline' : 'none',
                e($run['color'] ?? '#111827'),
                e($run['background'] ?? 'transparent'),
            );
            $text = $run['text'] ?? '';
            if (($block['align'] ?? 'left') === 'justify') {
                $text = $this->normalizeSoftLineBreaks($text);
            }
            $text = str_replace("\n", '<br>', e($text));
            $runsHtml .= '<span style="'.$runStyle.'">'.$text.'</span>';
        }

        return '<p style="'.$style.'">'.$runsHtml.'</p>';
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
     * @param  array<string, mixed>  $data
     */
    private function renderList(array $block, array $data): string
    {
        $tag = ($block['listKind'] ?? 'ul') === 'ol' ? 'ol' : 'ul';
        $kind = $tag;
        $items = '';
        $index = 1;

        foreach ($block['items'] ?? [] as $item) {
            $runsHtml = '';
            foreach ($item['runs'] ?? [] as $run) {
                if (($run['type'] ?? null) === 'placeholder') {
                    $runsHtml .= e($this->resolver->resolve($run['path'] ?? '', $data));
                } else {
                    $runsHtml .= e($run['text'] ?? '');
                }
            }

            $level = (int) ($item['level'] ?? 0);
            $indentMm = 8 + ($level * 6) + (float) ($block['indentLeftMm'] ?? 0);
            $bullet = $kind === 'ol' ? $index.'. ' : chr(149).' ';
            $items .= '<li style="margin:0;line-height:5mm;padding-left:'.$indentMm.'mm;list-style:none;">'.$bullet.$runsHtml.'</li>';
            $index++;
        }

        return '<'.$tag.' style="'.$this->blockOuterStyle($block, 0, 8).'margin:0;padding:0;list-style:none;">'.$items.'</'.$tag.'>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderTable(array $block, array $data): string
    {
        $columns = array_values(array_filter($block['columns'] ?? [], fn ($col) => ($col['visible'] ?? true)));
        $dataSource = $block['dataSource'] ?? null;
        $rows = $block['rows'] ?? [];
        $isStaticTable = $dataSource === null;

        if ($dataSource) {
            $rows = $this->expandDataSource($dataSource, $data);
        }

        $borderConfig = $this->normalizeTableBorder($block);
        $tableAlign = e($block['align'] ?? 'left');
        $tableWidthPct = max(20, min(100, (int) ($block['widthPct'] ?? 100)));
        $tableMargin = match ($block['align'] ?? 'left') {
            'center' => 'margin-left:auto;margin-right:auto;',
            'right' => 'margin-left:auto;margin-right:0;',
            default => '',
        };
        $colCount = count($columns);
        $hasHeader = $block['showHeader'] ?? true;
        $rowCount = ($hasHeader ? 1 : 0) + count($rows);
        $colWidthsPct = $this->normalizedColumnWidthPcts($columns);
        $cellPadding = $this->defaultTableCellPadding();
        $headerFontPt = is_string($dataSource) && $dataSource !== '' ? 10.0 : 9.0;
        $bodyFontPt = 10.0;
        foreach ($columns as $col) {
            $style = is_array($col['cellStyle'] ?? null) ? $col['cellStyle'] : [];
            $bodyFontPt = max($bodyFontPt, (float) ($style['fontSizePt'] ?? 10));
        }
        $headerRowHeightMm = $this->tableRowHeightMm($headerFontPt, $cellPadding);
        $bodyRowHeightMm = $this->tableRowHeightMm($bodyFontPt, $cellPadding);
        $wrapperStyle = sprintf(
            'padding-top:%spt;padding-bottom:%spt;padding-left:%smm;padding-right:%smm;text-align:%s;box-sizing:border-box;',
            (float) ($block['spaceBeforePt'] ?? 0),
            (float) ($block['spaceAfterPt'] ?? 8),
            (float) ($block['indentLeftMm'] ?? 0),
            (float) ($block['indentRightMm'] ?? 0),
            $tableAlign,
        );
        $html = '<div style="'.$wrapperStyle.'"><table style="width:'.$tableWidthPct.'%;border-collapse:collapse;table-layout:fixed;'.$tableMargin.'">';
        $html .= '<colgroup>';
        foreach ($colWidthsPct as $widthPct) {
            $html .= '<col style="width:'.$widthPct.'%;">';
        }
        $html .= '</colgroup>';

        if ($hasHeader) {
            $html .= '<thead><tr>';
            foreach ($columns as $colIndex => $col) {
                $headerPadding = $this->cellPaddingCss($isStaticTable ? ($col['headerPaddingMm'] ?? null) : null);
                $headerStyle = sprintf(
                    'width:%s%%;padding:%s;text-align:%s;vertical-align:%s;height:%smm;min-height:%smm;line-height:%smm;box-sizing:border-box;overflow:hidden;%s%s%s',
                    $colWidthsPct[$colIndex],
                    $headerPadding,
                    e($col['align'] ?? 'left'),
                    e($this->normalizeVerticalAlign($isStaticTable ? ($col['verticalAlign'] ?? null) : ($col['verticalAlign'] ?? 'middle'), 'middle')),
                    $headerRowHeightMm,
                    $headerRowHeightMm,
                    max(3.2, $headerFontPt * 0.352778 * 1.2),
                    $this->tableCellBorderCss($borderConfig, 0, $colIndex, $rowCount, $colCount),
                    ! empty($col['headerBackground']) ? 'background:'.e($col['headerBackground']).';' : 'background:#f9fafb;',
                    $isStaticTable ? '' : 'font-size:10pt;text-transform:uppercase;',
                );
                $headerContent = ! empty($col['headerRuns']) && is_array($col['headerRuns'])
                    ? $this->renderInlineRuns($col['headerRuns'], $data, $col['format'] ?? 'text')
                    : e($col['label'] ?? '');
                $html .= '<th style="'.$headerStyle.'">'.$headerContent.'</th>';
            }
            $html .= '</tr></thead>';
        }

        $html .= '<tbody>';
        $rowIndex = 0;
        foreach ($rows as $row) {
            $bg = ($block['zebra'] ?? false) && $rowIndex % 2 === 1 ? 'background:#f9fafb;' : '';
            $html .= '<tr style="'.$bg.'">';
            $colIndex = 0;
            $gridRowIndex = ($hasHeader ? 1 : 0) + $rowIndex;
            foreach ($columns as $col) {
                $field = $col['field'] ?? '';
                $cell = is_array($row)
                    ? ($row[$field] ?? $row[$colIndex] ?? '')
                    : '';
                $cellAlign = is_array($cell) ? ($cell['align'] ?? $col['align'] ?? 'left') : ($col['align'] ?? 'left');
                $cellVerticalAlign = is_array($cell)
                    ? ($cell['verticalAlign'] ?? $col['verticalAlign'] ?? 'top')
                    : ($col['verticalAlign'] ?? 'top');
                $cellBackground = is_array($cell) ? ($cell['background'] ?? null) : null;
                $colspan = is_array($cell) ? (int) ($cell['colspan'] ?? 1) : 1;
                $rowspan = is_array($cell) ? (int) ($cell['rowspan'] ?? 1) : 1;
                $cellStyle = sprintf(
                    'width:%s%%;padding:%s;text-align:%s;vertical-align:%s;height:%smm;min-height:%smm;line-height:%smm;font-size:%spt;box-sizing:border-box;overflow:hidden;%s%s',
                    $colWidthsPct[$colIndex],
                    $this->cellPaddingCss($isStaticTable && is_array($cell) ? ($cell['paddingMm'] ?? null) : null),
                    e($cellAlign),
                    e($this->normalizeVerticalAlign($cellVerticalAlign, 'middle')),
                    $bodyRowHeightMm,
                    $bodyRowHeightMm,
                    max(3.2, $bodyFontPt * 0.352778 * 1.2),
                    $bodyFontPt,
                    $this->tableCellBorderCss($borderConfig, $gridRowIndex, $colIndex, $rowCount, $colCount),
                    $cellBackground ? 'background:'.e($cellBackground).';' : '',
                );
                $cellAttrs = '';
                if ($colspan > 1) {
                    $cellAttrs .= ' colspan="'.$colspan.'"';
                }
                if ($rowspan > 1) {
                    $cellAttrs .= ' rowspan="'.$rowspan.'"';
                }
                $html .= '<td style="'.$cellStyle.'"'.$cellAttrs.'>';
                if (is_array($cell) && array_key_exists('runs', $cell)) {
                    $html .= $this->renderInlineRuns($cell['runs'] ?? [], $data, $col['format'] ?? 'text');
                } else {
                    $html .= $this->renderDataCellValue($cell, $data, $col);
                }
                $html .= '</td>';
                $colIndex++;
            }
            $html .= '</tr>';
            $rowIndex++;
        }
        $html .= '</tbody></table></div>';

        return $html;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return list<float>
     */
    private function normalizedColumnWidthPcts(array $columns): array
    {
        if ($columns === []) {
            return [];
        }

        $pcts = [];
        $sum = 0.0;
        foreach ($columns as $col) {
            $pct = max(0, (float) ($col['widthPct'] ?? 0));
            $pcts[] = $pct;
            $sum += $pct;
        }

        if ($sum <= 0) {
            $equal = round(100 / count($columns), 2);

            return array_fill(0, count($columns), $equal);
        }

        return array_map(fn (float $pct) => round(($pct / $sum) * 100, 2), $pcts);
    }

    /**
     * @param  array<int, array<string, mixed>>|list<mixed>  $runs
     * @param  array<string, mixed>  $data
     */
    private function renderInlineRuns(array|string|int|float|null $runs, array $data, string $format = 'text'): string
    {
        if (! is_array($runs)) {
            return e($this->formatValue($runs, $format));
        }

        if (! array_is_list($runs) && isset($runs['runs']) && is_array($runs['runs'])) {
            $runs = $runs['runs'];
        }

        if ($runs === []) {
            return '—';
        }

        $html = '';
        foreach (PrintLayoutRunText::withSoftSpaces($runs) as $run) {
            if (! is_array($run)) {
                $html .= e($this->formatValue($run, $format));

                continue;
            }

            if (($run['type'] ?? null) === 'placeholder') {
                $html .= e($this->resolver->resolve($run['path'] ?? '', $data));

                continue;
            }

            $fontFamily = PrintLayoutStyleMap::normalizeFont($run['fontFamily'] ?? 'Arial');
            $runStyle = sprintf(
                'font-family:%s;font-size:%spt;font-weight:%s;font-style:%s;text-decoration:%s;color:%s;background:%s;',
                $this->fontStack($fontFamily),
                $run['fontSizePt'] ?? 11,
                ($run['bold'] ?? false) ? '700' : '400',
                ($run['italic'] ?? false) ? 'italic' : 'normal',
                ($run['underline'] ?? false) ? 'underline' : 'none',
                e($run['color'] ?? '#111827'),
                e($run['background'] ?? 'transparent'),
            );
            $text = str_replace("\n", '<br>', e($run['text'] ?? ''));
            $html .= '<span style="'.$runStyle.'">'.$text.'</span>';
        }

        return $html !== '' ? $html : '—';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $col
     */
    private function renderDataCellValue(mixed $cell, array $data, array $col): string
    {
        $format = $col['format'] ?? 'text';
        $value = is_array($cell) ? ($cell['value'] ?? $cell['text'] ?? '') : $cell;
        $text = e($this->formatValue($value, $format));
        $style = is_array($col['cellStyle'] ?? null) ? $col['cellStyle'] : null;

        if (! is_array($style) || $style === []) {
            return $text !== '' ? $text : '—';
        }

        $fontFamily = PrintLayoutStyleMap::normalizeFont($style['fontFamily'] ?? 'Arial');
        $whiteSpace = ($style['whiteSpace'] ?? '') === 'pre-line' ? 'white-space:pre-line;' : '';
        $runStyle = sprintf(
            'font-family:%s;font-size:%spt;font-weight:%s;font-style:%s;text-decoration:%s;color:%s;background:%s;%s',
            $this->fontStack($fontFamily),
            $style['fontSizePt'] ?? 11,
            ($style['bold'] ?? false) ? '700' : '400',
            ($style['italic'] ?? false) ? 'italic' : 'normal',
            ($style['underline'] ?? false) ? 'underline' : 'none',
            e($style['color'] ?? '#111827'),
            e($style['background'] ?? 'transparent'),
            $whiteSpace,
        );

        return '<span style="'.$runStyle.'">'.($text !== '' ? $text : '—').'</span>';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function expandDataSource(string $source, array $data): array
    {
        $key = match ($source) {
            'items' => 'items',
            'settlements' => 'settlements',
            'fiscal_items' => 'fiscal_items',
            'titles' => 'titles',
            default => $source,
        };

        $rows = $data[$key] ?? [];

        return is_array($rows) ? $rows : [];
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
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderImage(array $block, array $data): string
    {
        $src = $block['src'] ?? '';
        if (str_starts_with($src, '{{')) {
            $src = $this->resolver->resolveString($src, $data);
        }

        $widthMm = max(8, (float) ($block['widthMm'] ?? 40));
        $heightMm = max(10, $widthMm * 0.42);
        $width = 'width:'.$widthMm.'mm;';
        $align = $block['align'] ?? 'left';
        $margin = match ($align) {
            'center' => 'margin-left:auto;margin-right:auto;',
            'right' => 'margin-left:auto;',
            default => '',
        };
        $outer = $this->blockOuterStyle($block, 0, 8);

        if ($src === '') {
            $placeholder = sprintf(
                'height:%smm;border:0.4pt dashed #cbd5e1;background:#f8fafc;border-radius:1mm;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:7pt;letter-spacing:0.04em;',
                $heightMm,
            );

            return '<div style="text-align:'.e($align).';'.$outer.'"><div style="'.$width.$margin.$placeholder.'">LOGO</div></div>';
        }

        return '<div style="text-align:'.e($align).';'.$outer.'"><img src="'.e($src).'" alt="" style="'.$width.'height:'.$heightMm.'mm;object-fit:contain;'.$margin.'display:block;" /></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderPagenum(array $block, array $data): string
    {
        $format = $block['format'] ?? '{pagina} / {paginas}';
        $current = (int) ($data['__printPage']['current'] ?? 1);
        $total = (int) ($data['__printPage']['total'] ?? 1);
        $parts = preg_split('/(\{pagina\}|\{paginas\})/', $format, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $html = '';

        foreach ($parts as $part) {
            $html .= match ($part) {
                '{pagina}' => '<span class="print-page-current">'.$current.'</span>',
                '{paginas}' => '<span class="print-page-total">'.$total.'</span>',
                default => e($part),
            };
        }

        $align = $block['align'] ?? 'right';
        $escapedFormat = e($format);
        $outer = $this->blockOuterStyle($block, 0, 8);

        return '<p class="print-pagenum" data-format="'.$escapedFormat.'" style="margin:0;text-align:'.e($align).';font-size:9pt;color:#6b7280;'.$outer.'">'.$html.'</p>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderKv(array $block, array $data): string
    {
        $label = e($block['label'] ?? '');
        $value = e($this->resolver->resolveString($block['value'] ?? '', $data));
        $labelColor = e($block['labelColor'] ?? '#6b7280');
        $valueColor = e($block['valueColor'] ?? '#111827');
        $valueBold = ($block['valueBold'] ?? true) ? '700' : '400';
        $fontSizePt = (float) ($block['fontSizePt'] ?? 0);
        $lineHeight = (float) ($block['lineHeight'] ?? 1.15);
        $fontFamily = isset($block['fontFamily'])
            ? PrintLayoutStyleMap::normalizeFont((string) $block['fontFamily'])
            : null;
        $fontStack = $fontFamily
            ? $this->fontStack($fontFamily)
            : '';
        $fontCss = $fontStack !== '' ? 'font-family:'.$fontStack.';' : '';
        $sizeCss = $fontSizePt > 0 ? 'font-size:'.$fontSizePt.'pt;' : '';
        $outer = $this->blockOuterStyle($block, 0, (float) ($block['spaceAfterPt'] ?? 4));

        return '<div class="kv-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;min-height:0;line-height:'.$lineHeight.';'.$fontCss.$sizeCss.$outer.'"><span style="color:'.$labelColor.';">'.$label.'</span><span style="font-weight:'.$valueBold.';color:'.$valueColor.';text-align:right;">'.$value.'</span></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderSignature(array $block, array $data): string
    {
        $name = e($this->resolver->resolveString($block['namePlaceholder'] ?? '{{parceiro.nome}}', $data));
        $label = e($block['label'] ?? 'Assinatura');
        $widthPct = (float) ($block['lineWidthPct'] ?? 66);
        $outer = $this->blockOuterStyle($block, 32, 8);

        return <<<HTML
<div style="text-align:center;{$outer}">
<div style="border-top:1px solid #111827;width:{$widthPct}%;margin:0 auto;padding-top:4pt;">{$name}</div>
<div style="font-size:9pt;color:#6b7280;margin-top:4pt;">{$label}</div>
</div>
HTML;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderQr(array $block, array $data): string
    {
        $content = $this->resolver->resolveString($block['content'] ?? '', $data);
        if ($content === '') {
            $content = 'https://gestaohub.local/preview';
        }

        $align = e($block['align'] ?? 'left');
        $outer = $this->blockOuterStyle($block, 0, 8);
        $sizeMm = 28;
        $margin = match ($block['align'] ?? 'left') {
            'center' => 'margin-left:auto;margin-right:auto;',
            'right' => 'margin-left:auto;',
            default => '',
        };
        $png = $this->qrCodes->renderPng($content);

        if ($png !== '') {
            $src = 'data:image/png;base64,'.base64_encode($png);

            return '<div style="text-align:'.$align.';'.$outer.'"><img src="'.$src.'" alt="" style="width:'.$sizeMm.'mm;height:'.$sizeMm.'mm;object-fit:contain;'.$margin.'display:block;" /></div>';
        }

        return '<div style="text-align:'.$align.';'.$outer.'"><div style="width:'.$sizeMm.'mm;height:'.$sizeMm.'mm;border:0.4pt dashed #cbd5e1;background:#f8fafc;'.$margin.'display:flex;align-items:center;justify-content:center;color:#94a3b8;font-family:monospace;font-size:8pt;word-break:break-all;padding:1mm;box-sizing:border-box;">'.e($content).'</div></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderBarcode(array $block, array $data): string
    {
        $content = $this->resolver->resolveString($block['content'] ?? '', $data);
        if ($content === '' || preg_match('/\{\{[^}]+\}\}/', $content)) {
            $content = '7891234567890';
        }

        $align = e($block['align'] ?? 'left');
        $outer = $this->blockOuterStyle($block, 0, 8);
        $widthMm = 80;
        $heightMm = 14;
        $margin = match ($block['align'] ?? 'left') {
            'center' => 'margin-left:auto;margin-right:auto;',
            'right' => 'margin-left:auto;',
            default => '',
        };
        $png = $this->barcodes->renderPng($content, 'auto', 2, 40);
        $imgHtml = '';

        if ($png !== '') {
            $src = 'data:image/png;base64,'.base64_encode($png);
            $imgHtml = '<img src="'.$src.'" alt="" style="width:'.$widthMm.'mm;height:'.$heightMm.'mm;object-fit:contain;'.$margin.'display:block;" />';
        } else {
            $imgHtml = '<div style="width:'.$widthMm.'mm;height:'.$heightMm.'mm;border:0.4pt dashed #cbd5e1;background:#f8fafc;'.$margin.'"></div>';
        }

        return '<div style="text-align:'.$align.';'.$outer.'">'.$imgHtml.'<div style="margin:0;font-family:monospace;font-size:8pt;line-height:4mm;text-align:'.$align.';">'.e($content).'</div></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderDivider(array $block): string
    {
        $color = e($block['color'] ?? '#d1d5db');
        $thickness = max(0.5, (float) ($block['thicknessPt'] ?? 1));
        $width = max(10, min(100, (float) ($block['widthPct'] ?? 100)));
        $lineStyle = ($block['lineStyle'] ?? 'solid') === 'dashed' ? 'dashed' : 'solid';
        $outer = $this->blockOuterStyle($block, (float) ($block['spaceBeforePt'] ?? 4), (float) ($block['spaceAfterPt'] ?? 4));

        return '<div style="text-align:center;'.$outer.'"><hr style="border:none;border-top:'.$thickness.'pt '.$lineStyle.' '.$color.';width:'.$width.'%;margin:0 auto;" /></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderBox(array $block, array $data): string
    {
        $css = PrintLayoutContainerStyle::containerCss($block);
        $accent = PrintLayoutContainerStyle::normalizeAccentBar(
            is_array($block['accentBar'] ?? null) ? $block['accentBar'] : null,
        );
        $accentHtml = '';

        if ($accent) {
            $pos = match ($accent['side']) {
                'top' => 'top:0;left:0;right:0;height:'.$accent['widthMm'].'mm;width:auto;',
                'right' => 'top:0;right:0;bottom:0;width:'.$accent['widthMm'].'mm;',
                'bottom' => 'bottom:0;left:0;right:0;height:'.$accent['widthMm'].'mm;width:auto;',
                default => 'top:0;left:0;bottom:0;width:'.$accent['widthMm'].'mm;',
            };
            $accentHtml = '<div style="position:absolute;'.$pos.'background:'.e($accent['color']).';"></div>';
        }

        $inner = $this->renderBlocks($block['blocks'] ?? [], $data);
        $spacing = $this->blockSpacingStyle($block, 0, 8);

        return '<div style="'.$spacing.'"><div class="pl-box" style="'.$css.'">'.$accentHtml.$inner.'</div></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderColumns(array $block, array $data): string
    {
        $gap = (float) ($block['gapMm'] ?? 4);
        $align = match ($block['verticalAlign'] ?? 'top') {
            'middle' => 'center',
            'bottom' => 'flex-end',
            default => 'flex-start',
        };
        $cols = is_array($block['columns'] ?? null) ? $block['columns'] : [];
        $count = count($cols);
        $totalGapMm = $gap * max(0, $count - 1);
        $sumPct = 0.0;
        $pcts = [];

        foreach ($cols as $col) {
            $pct = max(1.0, (float) ($col['widthPct'] ?? ($count > 0 ? (100 / $count) : 50)));
            $pcts[] = $pct;
            $sumPct += $pct;
        }

        if ($sumPct <= 0) {
            $sumPct = 100;
        }

        $html = '<div style="'.$this->blockSpacingStyle($block, 0, 8).'"><div class="pl-columns" style="display:flex;gap:'.$gap.'mm;align-items:'.$align.';width:100%;box-sizing:border-box;">';

        foreach ($cols as $index => $col) {
            // widthPct = fração do espaço útil (após gaps), igual ao PDF — evita 50%+50%+gap estourar a margem.
            $fraction = $pcts[$index] / $sumPct;
            $basis = 'calc((100% - '.$totalGapMm.'mm) * '.$fraction.')';
            $html .= '<div class="pl-column" style="flex:0 0 '.$basis.';max-width:'.$basis.';min-width:0;box-sizing:border-box;">';
            $html .= $this->renderBlocks($col['blocks'] ?? [], $data);
            $html .= '</div>';
        }

        return $html.'</div></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $data
     */
    private function renderBanner(array $block, array $data): string
    {
        $css = PrintLayoutContainerStyle::containerCss($block);
        $align = e($block['align'] ?? 'left');
        $runsHtml = '';

        foreach ($block['runs'] ?? [] as $run) {
            if (($run['type'] ?? null) === 'placeholder') {
                $runsHtml .= e($this->resolver->resolve($run['path'] ?? '', $data));

                continue;
            }

            $runStyle = sprintf(
                'font-family:%s,sans-serif;font-size:%spt;font-weight:%s;font-style:%s;color:%s;',
                e(PrintLayoutStyleMap::normalizeFont($run['fontFamily'] ?? 'Arial')),
                $run['fontSizePt'] ?? 12,
                ($run['bold'] ?? false) ? '700' : '400',
                ($run['italic'] ?? false) ? 'italic' : 'normal',
                e($run['color'] ?? '#ffffff'),
            );
            $runsHtml .= '<span style="'.$runStyle.'">'.e($run['text'] ?? '').'</span>';
        }

        return '<div style="'.$this->blockSpacingStyle($block, 0, 8).'"><div class="pl-banner" style="'.$css.'text-align:'.$align.';">'.$runsHtml.'</div></div>';
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderSpacer(array $block): string
    {
        $h = max(0.5, (float) ($block['heightMm'] ?? 6));

        return '<div class="pl-spacer" style="height:'.$h.'mm;line-height:0;font-size:0;">&nbsp;</div>';
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function renderCustomHtml(array $block): string
    {
        $html = PrintLayoutHtmlSanitizer::sanitize((string) ($block['html'] ?? ''));
        $css = PrintLayoutHtmlSanitizer::sanitizeStyle((string) ($block['css'] ?? ''));
        $styleTag = $css !== '' ? '<style>'.$css.'</style>' : '';

        return '<div class="pl-custom-html" style="'.$this->blockOuterStyle($block, 0, 8).'">'.$styleTag.$html.'</div>';
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $data
     */
    private function renderAbsolutes(array $blocks, array $data): string
    {
        $html = '';

        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'absolute') {
                // wrap non-absolute from design.absolutes
                if (! is_array($block)) {
                    continue;
                }
            }

            if (! $this->resolver->isVisible($block['visibleWhen'] ?? null, $data)) {
                continue;
            }

            $x = (float) ($block['xMm'] ?? 0);
            $y = (float) ($block['yMm'] ?? 0);
            $w = (float) ($block['widthMm'] ?? 40);
            $z = (int) ($block['zIndex'] ?? 10);
            $inner = ($block['type'] ?? null) === 'absolute'
                ? $this->renderBlocks($block['blocks'] ?? [], $data)
                : $this->renderBlocks([$block], $data);

            $html .= sprintf(
                '<div class="pl-absolute" style="position:absolute;left:%smm;top:%smm;width:%smm;z-index:%s;">%s</div>',
                $x,
                $y,
                $w,
                $z,
                $inner,
            );
        }

        return $html;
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

    /**
     * @param  array<string, mixed>  $page
     */
    private function renderPageBands(array $page): string
    {
        $html = '';
        $headerBand = $page['headerBand'] ?? null;
        $footerBand = $page['footerBand'] ?? null;

        if (is_array($headerBand) && ! empty($headerBand['fill'])) {
            $h = (float) ($headerBand['heightMm'] ?? 8);
            $html .= '<div class="pl-header-band" style="position:absolute;left:0;top:0;right:0;height:'.$h.'mm;background:'.e($headerBand['fill']).';"></div>';
        }

        if (is_array($footerBand) && ! empty($footerBand['fill'])) {
            $h = (float) ($footerBand['heightMm'] ?? 8);
            $html .= '<div class="pl-footer-band" style="position:absolute;left:0;bottom:0;right:0;height:'.$h.'mm;background:'.e($footerBand['fill']).';"></div>';
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function renderWatermark(array $page): string
    {
        $wm = $page['watermark'] ?? null;

        if (! is_array($wm) || empty($wm['text'])) {
            return '';
        }

        $opacity = max(0.05, min(0.4, (float) ($wm['opacity'] ?? 0.15)));
        $rotate = (int) ($wm['rotateDeg'] ?? -30);
        $color = e($wm['color'] ?? '#9ca3af');

        return sprintf(
            '<div class="pl-watermark" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;z-index:0;opacity:%s;transform:rotate(%sdeg);color:%s;font-size:48pt;font-weight:700;letter-spacing:0.08em;">%s</div>',
            $opacity,
            $rotate,
            $color,
            e($wm['text']),
        );
    }

    /**
     * Espaçamento externo do bloco (antes/depois + recuos laterais).
     *
     * @param  array<string, mixed>  $block
     */
    private function blockOuterStyle(array $block, float $defaultBefore = 0, float $defaultAfter = 8): string
    {
        return $this->blockSpacingStyle($block, $defaultBefore, $defaultAfter);
    }

    /**
     * Espaçamento externo do bloco — padding para não colapsar como margens CSS.
     *
     * @param  array<string, mixed>  $block
     */
    private function blockSpacingStyle(array $block, float $defaultBefore = 0, float $defaultAfter = 8): string
    {
        $before = (float) ($block['spaceBeforePt'] ?? $defaultBefore);
        $after = (float) ($block['spaceAfterPt'] ?? $defaultAfter);
        $left = (float) ($block['indentLeftMm'] ?? 0);
        $right = (float) ($block['indentRightMm'] ?? 0);

        return sprintf(
            'padding:%spt %smm %spt %smm;box-sizing:border-box;',
            $before,
            $right,
            $after,
            $left,
        );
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

    /**
     * @param  array{widthMm: float, heightMm: float, orientation: string}  $dimensions
     * @param  array<string, mixed>  $margin
     * @param  array<string, mixed>  $page
     */
    private function baseCss(array $dimensions, array $margin, array $page): string
    {
        $width = $dimensions['widthMm'];
        $height = $dimensions['heightMm'];
        $orientation = $dimensions['orientation'];
        $top = (float) $margin['topMm'];
        $right = (float) $margin['rightMm'];
        $bottom = (float) $margin['bottomMm'];
        $left = (float) $margin['leftMm'];
        $headerDist = (float) ($page['headerDistanceMm'] ?? 12.5);
        $footerDist = (float) ($page['footerDistanceMm'] ?? 12.5);
        $contentHeight = max($height - $top - $bottom, 40);
        $bg = '#ffffff';
        $gradient = PrintLayoutContainerStyle::normalizeGradient(
            is_array($page['backgroundGradient'] ?? null) ? $page['backgroundGradient'] : null,
        );

        if ($gradient) {
            $bg = sprintf(
                'linear-gradient(%sdeg, %s, %s)',
                $gradient['angle'],
                $gradient['from'],
                $gradient['to'],
            );
        } elseif (! empty($page['background'])) {
            $bg = (string) $page['background'];
        }

        $typography = $this->pageTypography($page);

        return <<<CSS
.print-doc { font-family: {$typography['fontStack']}; color: {$typography['color']}; font-size: {$typography['fontSizePt']}pt; line-height: {$typography['lineHeight']}; width: {$width}mm; min-height: {$height}mm; box-sizing: border-box; padding: {$top}mm {$right}mm {$bottom}mm {$left}mm; margin: 0 auto; background: {$bg}; display: flex; flex-direction: column; position: relative; overflow: hidden; }
.print-page-flow { display: flex; flex-direction: column; flex: 1 1 auto; min-height: {$contentHeight}mm; position: relative; z-index: 1; }
.print-header { flex-shrink: 0; padding-bottom: {$headerDist}mm; }
.print-footer { flex-shrink: 0; margin-top: auto; padding-top: {$footerDist}mm; }
.print-body { flex: 1 1 auto; min-height: 20mm; }
.page-break { page-break-after: always; break-after: page; height: 0; }
.pl-body-block { display: flow-root; width: 100%; box-sizing: border-box; }
.pl-column { display: flow-root; min-width: 0; }
.pl-box > *:last-child, .pl-column > *:last-child { padding-bottom: 0 !important; }
{$this->printTypographyResetCss()}
CSS;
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

    /**
     * @param  array<string, mixed>|null  $paddingMm
     */
    private function cellPaddingCss(?array $paddingMm): string
    {
        $defaults = [
            'topMm' => 1.5,
            'rightMm' => 2.0,
            'bottomMm' => 1.5,
            'leftMm' => 2.0,
        ];

        $padding = is_array($paddingMm) ? array_merge($defaults, $paddingMm) : $defaults;

        return sprintf(
            '%smm %smm %smm %smm',
            (float) ($padding['topMm'] ?? $defaults['topMm']),
            (float) ($padding['rightMm'] ?? $defaults['rightMm']),
            (float) ($padding['bottomMm'] ?? $defaults['bottomMm']),
            (float) ($padding['leftMm'] ?? $defaults['leftMm']),
        );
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
     * @param  array{enabled: bool, color: string, widthPt: float, outer: bool, horizontal: bool, vertical: bool}  $border
     */
    private function tableCellBorderCss(array $border, int $rowIndex, int $colIndex, int $rowCount, int $colCount): string
    {
        if (! $border['enabled']) {
            return 'border-top:none;border-right:none;border-bottom:none;border-left:none;';
        }

        $line = sprintf('%spt solid %s', $border['widthPt'], e($border['color']));
        $top = (($rowIndex === 0 && $border['outer']) || ($rowIndex > 0 && $border['horizontal'])) ? $line : 'none';
        $left = (($colIndex === 0 && $border['outer']) || ($colIndex > 0 && $border['vertical'])) ? $line : 'none';
        $bottom = ($rowIndex === $rowCount - 1 && $border['outer']) ? $line : 'none';
        $right = ($colIndex === $colCount - 1 && $border['outer']) ? $line : 'none';

        return sprintf(
            'border-top:%s;border-right:%s;border-bottom:%s;border-left:%s;',
            $top,
            $right,
            $bottom,
            $left,
        );
    }
}
