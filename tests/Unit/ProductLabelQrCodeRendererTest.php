<?php

use App\Services\ProductLabels\ProductLabelQrCodeRenderer;

test('renderer gera svg para qr code', function () {
    $renderer = new ProductLabelQrCodeRenderer;

    $svg = $renderer->renderSvg('https://example.com/produto/123');

    expect($svg)->toContain('<svg');
    expect($svg)->toContain('</svg>');
});

test('renderer retorna vazio para conteúdo em branco', function () {
    $renderer = new ProductLabelQrCodeRenderer;

    expect($renderer->renderSvg(''))->toBe('');
    expect($renderer->renderSvg('   '))->toBe('');
});
