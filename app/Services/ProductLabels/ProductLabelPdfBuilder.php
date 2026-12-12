<?php

namespace App\Services\ProductLabels;

use App\Models\ProductLabel;
use FPDF;
use Illuminate\Http\Response;

class ProductLabelPdfBuilder
{
    public function __construct(
        private readonly ProductLabelQrCodeRenderer $qrCodes,
        private readonly ProductLabelBarcodeRenderer $barcodes,
        private readonly ProductLabelImageLoader $images,
    ) {}

    /**
     * @param  array{
     *     label: ProductLabel,
     *     layout: array<string, mixed>,
     *     pages: list<list<array<string, mixed>|null>>,
     *     branch: mixed,
     * }  $sheet
     */
    public function build(array $sheet): string
    {
        $layout = $sheet['layout'];
        $pageWidth = (float) $layout['page_width_mm'];
        $pageHeight = (float) $layout['page_height_mm'];

        // FPDF _getpagesize() always stores [min, max]. Landscape then swaps back to
        // [width, height]. Using the stored orientation (often "portrait" on a 100×35
        // two-column sheet) would rotate the page and clip the second column.
        $orientation = $pageWidth >= $pageHeight ? 'L' : 'P';
        $pdf = new FPDF($orientation, 'mm', [$pageWidth, $pageHeight]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        foreach ($sheet['pages'] as $pageCells) {
            $this->renderPage($pdf, $layout, $pageCells);
        }

        return $pdf->Output('S');
    }

    /**
     * @param  array{
     *     label: ProductLabel,
     *     layout: array<string, mixed>,
     *     pages: list<list<array<string, mixed>|null>>,
     *     branch: mixed,
     * }  $sheet
     */
    public function toResponse(array $sheet, string $filename = 'etiquetas.pdf', bool $inline = true): Response
    {
        $binary = $this->build($sheet);
        $disposition = ($inline ? 'inline' : 'attachment').'; filename="'.$filename.'"';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    /**
     * @param  list<array<string, mixed>|null>  $pageCells
     * @param  array<string, mixed>  $layout
     */
    private function renderPage(FPDF $pdf, array $layout, array $pageCells): void
    {
        $pdf->AddPage();

        $columns = (int) $layout['columns'];
        $labelWidth = (float) $layout['label_width_mm'];
        $labelHeight = (float) $layout['label_height_mm'];
        $gapX = (float) $layout['gap_x_mm'];
        $gapY = (float) $layout['gap_y_mm'];
        $marginLeft = (float) $layout['margin_left_mm'];
        $marginTop = (float) $layout['margin_top_mm'];

        foreach ($pageCells as $index => $cell) {
            if ($cell === null) {
                continue;
            }

            $col = $index % $columns;
            $row = intdiv($index, $columns);
            $cellX = $marginLeft + $col * ($labelWidth + $gapX);
            $cellY = $marginTop + $row * ($labelHeight + $gapY);

            $this->renderCell($pdf, $cell, $cellX, $cellY);
        }
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private function renderCell(FPDF $pdf, array $cell, float $cellX, float $cellY): void
    {
        foreach ($cell['elements'] ?? [] as $element) {
            $this->renderElement($pdf, $element, $cellX, $cellY);
        }
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function renderElement(FPDF $pdf, array $element, float $cellX, float $cellY): void
    {
        $type = $element['type'] ?? 'text';
        $x = $cellX + (float) ($element['x'] ?? 0);
        $y = $cellY + (float) ($element['y'] ?? 0);
        $w = (float) ($element['w'] ?? 10);
        $h = (float) ($element['h'] ?? 5);
        $style = $element['style'] ?? [];
        $content = (string) ($element['content'] ?? '');

        if ($type === 'text') {
            $this->renderText($pdf, $content, $x, $y, $w, $h, $style);

            return;
        }

        if ($type === 'barcode') {
            $this->renderBarcode($pdf, $element, $x, $y, $w, $h);

            return;
        }

        if ($type === 'qr') {
            $this->renderQr($pdf, $content, $x, $y, $w, $h);

            return;
        }

        if ($type === 'shape') {
            $this->renderShape($pdf, $style, $x, $y, $w, $h);

            return;
        }

        if ($type === 'image') {
            $this->renderImage($pdf, $element, $x, $y, $w, $h);
        }
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function renderText(FPDF $pdf, string $content, float $x, float $y, float $w, float $h, array $style): void
    {
        if ($content === '') {
            return;
        }

        $fontSize = max(6, (float) ($style['fontSize'] ?? 9));
        $fontWeight = ($style['fontWeight'] ?? '400') === '700' ? 'B' : '';
        $align = match ($style['align'] ?? 'left') {
            'center' => 'C',
            'right' => 'R',
            default => 'L',
        };

        $pdf->SetFont('Arial', $fontWeight, $fontSize);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetXY($x, $y);
        $pdf->MultiCell($w, min($h, $fontSize * 0.45), $this->encodeText($content), 0, $align);
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function renderBarcode(FPDF $pdf, array $element, float $x, float $y, float $w, float $h): void
    {
        $style = $element['style'] ?? [];
        $content = (string) ($element['content'] ?? '');
        $value = $content;

        if ($value === '' || preg_match('/\{\{[^}]+\}\}/', $value)) {
            $value = '7891234567890';
        }

        $showText = (bool) ($style['showText'] ?? true);
        $textReserveMm = $showText ? 3.0 : 0.0;
        $boxHeight = max(2.0, $h - $textReserveMm);

        $png = $this->barcodes->renderPng(
            $value,
            (string) ($style['symbology'] ?? 'auto'),
        );

        if ($png !== '') {
            $this->placePng($pdf, $png, $x, $y, $w, $boxHeight, 'contain');
        }

        if ($showText && $content !== '') {
            $pdf->SetFont('Arial', '', 7);
            $pdf->SetTextColor(55, 65, 81);
            $pdf->SetXY($x, $y + $h - $textReserveMm);
            $pdf->Cell($w, 3, $this->encodeText($content), 0, 0, 'C');
        }
    }

    private function renderQr(FPDF $pdf, string $content, float $x, float $y, float $w, float $h): void
    {
        $value = $content;

        if ($value === '' || preg_match('/\{\{[^}]+\}\}/', $value)) {
            $value = 'https://gestaohub.local/preview';
        }

        $png = $this->qrCodes->renderPng($value);

        if ($png !== '') {
            $size = min($w, $h);
            $this->placePng($pdf, $png, $x, $y, $size, $size);
        }
    }

    private function placePng(FPDF $pdf, string $png, float $x, float $y, float $w, float $h, string $fit = 'fill'): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gestaohub-label-');

        if ($path === false) {
            return;
        }

        $file = $path.'.png';

        try {
            file_put_contents($file, $png);

            if ($fit === 'contain') {
                $size = @getimagesize($file);

                if ($size === false) {
                    return;
                }

                [$drawW, $drawH, $offsetX, $offsetY] = $this->fitImageBox($w, $h, (float) $size[0], (float) $size[1], 'contain');
                $pdf->Image($file, $x + $offsetX, $y + $offsetY, $drawW, $drawH);

                return;
            }

            $pdf->Image($file, $x, $y, $w, $h);
        } finally {
            @unlink($file);
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private function renderShape(FPDF $pdf, array $style, float $x, float $y, float $w, float $h): void
    {
        $pdf->SetDrawColor(156, 163, 175);

        if (($style['shape'] ?? 'line') === 'rect') {
            $pdf->Rect($x, $y, $w, $h);

            return;
        }

        $pdf->Line($x, $y, $x + $w, $y);
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function renderImage(FPDF $pdf, array $element, float $x, float $y, float $w, float $h): void
    {
        $style = $element['style'] ?? [];
        $bytes = $this->images->load($element['image_url'] ?? null);

        if ($bytes === '') {
            $pdf->SetDrawColor(156, 163, 175);
            $pdf->Rect($x, $y, $w, $h);

            return;
        }

        $this->placeImageBytes($pdf, $bytes, $x, $y, $w, $h, (string) ($style['fit'] ?? 'contain'));
    }

    private function placeImageBytes(FPDF $pdf, string $bytes, float $x, float $y, float $w, float $h, string $fit): void
    {
        $extension = str_starts_with($bytes, "\x89PNG") ? 'png' : 'jpg';
        $path = tempnam(sys_get_temp_dir(), 'gestaohub-label-img-');

        if ($path === false) {
            return;
        }

        $file = $path.'.'.$extension;

        try {
            file_put_contents($file, $bytes);
            $size = @getimagesize($file);

            if ($size === false) {
                return;
            }

            [$imgW, $imgH] = $size;
            [$drawW, $drawH, $offsetX, $offsetY] = $this->fitImageBox($w, $h, (float) $imgW, (float) $imgH, $fit);
            $pdf->Image($file, $x + $offsetX, $y + $offsetY, $drawW, $drawH);
        } finally {
            @unlink($file);
            @unlink($path);
        }
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function fitImageBox(float $boxW, float $boxH, float $imgW, float $imgH, string $fit): array
    {
        if ($imgW <= 0 || $imgH <= 0 || $boxW <= 0 || $boxH <= 0) {
            return [$boxW, $boxH, 0.0, 0.0];
        }

        if ($fit === 'fill') {
            return [$boxW, $boxH, 0.0, 0.0];
        }

        $scale = $fit === 'cover'
            ? max($boxW / $imgW, $boxH / $imgH)
            : min($boxW / $imgW, $boxH / $imgH);

        $drawW = $imgW * $scale;
        $drawH = $imgH * $scale;

        return [
            $drawW,
            $drawH,
            ($boxW - $drawW) / 2,
            ($boxH - $drawH) / 2,
        ];
    }

    private function encodeText(string $text): string
    {
        $encoded = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);

        return $encoded !== false ? $encoded : $text;
    }
}
