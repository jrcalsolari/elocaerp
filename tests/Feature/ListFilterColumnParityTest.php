<?php

use App\Support\Http\ListFilterColumnParity;
use App\Support\Tql\CommercialDocumentTqlFields;

test('export columns for commercial documents have matching TQL fields', function () {
    expect(ListFilterColumnParity::commercialDocumentGaps())->toBe([]);
});

test('module list export parity has no unresolved gaps', function () {
    expect(ListFilterColumnParity::gaps())->toBe([]);
});

test('relatório vendas usa o mesmo mapa TQL contextual da listagem', function () {
    $fieldKeys = array_keys(CommercialDocumentTqlFields::forReportTypes(['sale']));

    expect($fieldKeys)->toContain('customer', 'warehouse', 'salesperson');
});
