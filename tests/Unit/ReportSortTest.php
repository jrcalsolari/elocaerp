<?php

use App\Reports\Support\ReportSort;

test('sortRows ordena valores monetários formatados em pt-BR', function () {
    $rows = [
        ['total' => '1.000,00'],
        ['total' => '250,50'],
        ['total' => '10.000,00'],
    ];

    $sorted = ReportSort::sortRows($rows, 'total', 'asc');

    expect(array_column($sorted, 'total'))->toBe(['250,50', '1.000,00', '10.000,00']);
});

test('markSortableColumns marca colunas exceto blocos de texto longo', function () {
    $columns = ReportSort::markSortableColumns([
        ['key' => 'name', 'label' => 'Nome'],
        ['key' => 'notes', 'label' => 'Observações'],
    ]);

    expect($columns[0]['sortable'])->toBeTrue()
        ->and($columns[1]['sortable'])->toBeFalse();
});
