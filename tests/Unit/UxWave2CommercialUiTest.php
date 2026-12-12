<?php

test('create de orçamento não pré-escolhe o primeiro cliente nem o primeiro produto', function () {
    $overlay = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/QuotationCreateForm.jsx'));
    $page = file_get_contents(resource_path('js/Pages/Commercial/Quotations/Create.jsx'));

    foreach ([$overlay, $page] as $source) {
        expect($source)->toContain('resolveInitialPartnerId')
            ->and($source)->toContain('items: []')
            ->and($source)->not->toContain('partners[0]')
            ->and($source)->not->toContain('products[0]')
            ->and($source)->not->toContain('firstProduct');
    }
});

test('create de venda não pré-escolhe o primeiro cliente nem o primeiro produto', function () {
    $source = file_get_contents(resource_path('js/Pages/Operation/Sales/Partials/SaleCreateForm.jsx'));

    expect($source)->toContain('resolveInitialPartnerId')
        ->and($source)->toContain('items: []')
        ->and($source)->not->toContain('partners[0]')
        ->and($source)->not->toContain('products[0]')
        ->and($source)->not->toContain('firstProduct');
});

test('create de locação começa sem cliente e sem linha de produto', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($source)->toContain('resolveInitialPartnerId')
        ->and($source)->toContain('items: []')
        ->and($source)->toContain("product_id: ''")
        ->and($source)->not->toContain('partners[0]')
        ->and($source)->not->toContain('products[0]');
});
