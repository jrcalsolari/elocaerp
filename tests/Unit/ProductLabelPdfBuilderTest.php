<?php

use App\Models\ProductLabel;
use App\Services\ProductLabels\ProductLabelBarcodeRenderer;
use App\Services\ProductLabels\ProductLabelPdfBuilder;
use App\Services\ProductLabels\ProductLabelPrintService;
use App\Services\ProductLabels\ProductLabelQrCodeRenderer;
use App\Support\ProductLabels\PaperPresets;

test('pdf builder gera binário pdf válido', function () {
    $label = ProductLabel::query()->make([
        'name' => 'PDF Teste',
        'paper_preset' => 'thermal_50x30',
        'page_width_mm' => 50,
        'page_height_mm' => 30,
        'orientation' => 'portrait',
        'label_width_mm' => 50,
        'label_height_mm' => 30,
        'columns' => 1,
        'rows' => 1,
        'gap_x_mm' => 0,
        'gap_y_mm' => 0,
        'margin_top_mm' => 0,
        'margin_right_mm' => 0,
        'margin_bottom_mm' => 0,
        'margin_left_mm' => 0,
        'design' => [
            'version' => 1,
            'elements' => [
                [
                    'id' => 't1',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 2,
                    'w' => 40,
                    'h' => 6,
                    'content' => '{{titulo}}',
                    'style' => ['fontSize' => 9, 'fontWeight' => '700', 'align' => 'left'],
                ],
                [
                    'id' => 'qr1',
                    'type' => 'qr',
                    'x' => 30,
                    'y' => 10,
                    'w' => 15,
                    'h' => 15,
                    'content' => 'https://example.com',
                    'style' => [],
                ],
                [
                    'id' => 'rect1',
                    'type' => 'shape',
                    'x' => 1,
                    'y' => 20,
                    'w' => 48,
                    'h' => 8,
                    'content' => '',
                    'style' => ['shape' => 'rect'],
                ],
                [
                    'id' => 'img1',
                    'type' => 'image',
                    'x' => 2,
                    'y' => 22,
                    'w' => 10,
                    'h' => 6,
                    'content' => '{{produto.imagem}}',
                    'style' => ['fit' => 'contain'],
                ],
            ],
        ],
    ]);

    $printService = app(ProductLabelPrintService::class);
    $sheet = $printService->buildPreviewSheet($label);
    $pdf = app(ProductLabelPdfBuilder::class)->build($sheet);

    expect(str_starts_with($pdf, '%PDF'))->toBeTrue();
    expect(strlen($pdf))->toBeGreaterThan(500);
});

test('pdf de duas colunas 100x35 usa a mesma folha da pre-visualizacao', function () {
    $label = ProductLabel::query()->make([
        'name' => 'Duas colunas 50x35',
        'paper_preset' => 'custom',
        'page_width_mm' => 100,
        'page_height_mm' => 35,
        'orientation' => 'portrait',
        'label_width_mm' => 50,
        'label_height_mm' => 35,
        'columns' => 2,
        'rows' => 1,
        'gap_x_mm' => 0,
        'gap_y_mm' => 0,
        'margin_top_mm' => 0,
        'margin_right_mm' => 0,
        'margin_bottom_mm' => 0,
        'margin_left_mm' => 0,
        'design' => PaperPresets::defaultDesign(),
    ]);

    $sheet = app(ProductLabelPrintService::class)->buildPreviewSheet($label);
    $pdf = app(ProductLabelPdfBuilder::class)->build($sheet);

    expect($sheet['pages'][0])->toHaveCount(2);
    expect(preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $box))->toBe(1);

    $mmToPt = 72 / 25.4;
    expect((float) $box[1])->toEqualWithDelta(100 * $mmToPt, 0.5)
        ->and((float) $box[2])->toEqualWithDelta(35 * $mmToPt, 0.5);
});

test('codigo de barras no pdf cabe na caixa com a mesma proporcao do svg', function () {
    $boxW = 48.0;
    $boxH = 7.0;
    $imageW = 110 * ProductLabelBarcodeRenderer::SVG_BAR_WIDTH;
    $imageH = ProductLabelBarcodeRenderer::SVG_HEIGHT;

    $builder = app(ProductLabelPdfBuilder::class);
    $fit = (new ReflectionClass($builder))->getMethod('fitImageBox');
    $fit->setAccessible(true);
    [$drawW, $drawH] = $fit->invoke($builder, $boxW, $boxH, $imageW, $imageH, 'contain');

    expect($drawW)->toBeLessThan($boxW)
        ->and($drawH)->toBeLessThanOrEqual($boxH)
        ->and($drawW / $drawH)->toEqualWithDelta($imageW / $imageH, 0.05);
});

test('barcode renderer gera png bytes', function () {
    $renderer = new ProductLabelBarcodeRenderer;

    $png = $renderer->renderPng('7891234567890');

    expect($png)->not->toBe('');
    expect(str_starts_with($png, "\x89PNG"))->toBeTrue();
});

test('qr renderer gera png bytes', function () {
    $renderer = new ProductLabelQrCodeRenderer;

    $png = $renderer->renderPng('https://example.com');

    expect($png)->not->toBe('');
    expect(str_starts_with($png, "\x89PNG"))->toBeTrue();
});
