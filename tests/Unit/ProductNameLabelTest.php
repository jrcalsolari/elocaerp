<?php

use App\Support\ProductNameLabel;

test('formata nome e sku com espaço antes do parêntese', function () {
    expect(ProductNameLabel::format('Martelo pneumático', 'MP-001'))
        ->toBe('Martelo pneumático (MP-001)');
});

test('omite sku vazio e nome vazio', function () {
    expect(ProductNameLabel::format('Martelo pneumático', null))->toBe('Martelo pneumático')
        ->and(ProductNameLabel::format('', 'MP-001'))->toBe('MP-001')
        ->and(ProductNameLabel::format(null, null))->toBe('');
});
