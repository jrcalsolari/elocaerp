<?php

use App\Models\Branch;
use App\Models\Product;
use App\Services\ProductLabels\ProductLabelPlaceholderResolver;

test('resolver substitui placeholders de produto', function () {
    $resolver = new ProductLabelPlaceholderResolver;

    $product = new Product([
        'name' => 'Martelo',
        'sku' => 'MAR-01',
        'gtin' => '7890000000001',
        'unit' => 'UN',
        'sale_price' => 25,
    ]);

    $map = $resolver->forProduct($product, new Branch(['name' => 'Matriz', 'document' => '123']));

    expect($resolver->resolve('{{produto.nome}} — {{produto.sku}}', $map))->toBe('Martelo — MAR-01');
    expect($resolver->resolve('{{filial.nome}}', $map))->toBe('Matriz');
});

test('resolver extrai tokens do design', function () {
    $resolver = new ProductLabelPlaceholderResolver;

    expect($resolver->extractTokensFromDesign([
        'elements' => [
            ['content' => '{{titulo}}'],
            ['content' => 'Cód: {{codigo}}'],
        ],
    ]))->toBe(['{{titulo}}', '{{codigo}}']);
});
