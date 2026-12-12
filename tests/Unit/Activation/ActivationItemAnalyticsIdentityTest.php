<?php

use App\Services\Activation\ActivationItemAnalyticsService;

test('SEM GTIN não junta produtos com código de fornecedor diferente', function () {
    $service = new ActivationItemAnalyticsService;

    $service->consume([
        'document' => ['document_kind' => 'nfce'],
        'items' => [
            [
                'description' => 'CIMENTO SUPREMO SACO 50KG',
                'barcode' => 'SEM GTIN',
                'supplier_code' => '999562',
                'ncm' => '25232910',
                'cst_icms' => '60',
                'quantity' => '1.0000',
                'total' => '40.00',
            ],
            [
                'description' => 'AREIA MEDIA M3',
                'barcode' => 'SEM GTIN',
                'supplier_code' => '100200',
                'ncm' => '25051000',
                'cst_icms' => '60',
                'quantity' => '2.0000',
                'total' => '80.00',
            ],
        ],
    ]);

    $result = $service->toArray();

    expect($result['product_count'])->toBe(2)
        ->and($result['identity'])->toBe('xml_sku')
        ->and(collect($result['top']['products'])->pluck('label')->all())
        ->toContain('AREIA MEDIA M3', 'CIMENTO SUPREMO SACO 50KG');
});

test('mesmo código de fornecedor com NCM diferente vira inconsistência do XML', function () {
    $service = new ActivationItemAnalyticsService;

    $service->consume([
        'document' => ['document_kind' => 'nfe'],
        'items' => [
            [
                'description' => 'CIMENTO SUPREMO SACO 50KG',
                'barcode' => 'SEM GTIN',
                'supplier_code' => '999562',
                'ncm' => '25232910',
                'cst_icms' => '60',
                'quantity' => '1',
                'total' => '10.00',
            ],
            [
                'description' => 'CIMENTO SUPREMO SACO 50KG',
                'barcode' => 'SEM GTIN',
                'supplier_code' => '999562',
                'ncm' => '25232990',
                'cst_icms' => '00',
                'quantity' => '1',
                'total' => '12.00',
            ],
        ],
    ]);

    $kinds = collect($service->toArray()['inconsistencies'])->pluck('kind')->all();

    expect($kinds)->toContain('ncm', 'icms_cst');
});
