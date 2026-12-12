<?php

use App\Reports\ReportCatalog;
use App\Reports\Support\ReportColumnRegistry;
use App\Support\Export\CommercialLineListExportColumns;
use App\Support\Export\PartnerListExportColumns;

test('registry de parceiros cobre colunas mínimas do export de listagem', function () {
    $definition = ReportCatalog::findOrFail('cadastros.clientes');
    $registryKeys = array_column(ReportColumnRegistry::columnsFor($definition) ?? [], 'key');
    $exportKeys = array_column(PartnerListExportColumns::definitions(), 'key');

    expect($registryKeys)->not->toBeEmpty()
        ->and($registryKeys)->toEqual($exportKeys);
});

test('registry comercial inclui colunas essenciais de vendas', function () {
    $definition = ReportCatalog::findOrFail('vendas.vendas');
    $columns = ReportColumnRegistry::columnsFor($definition);
    $keys = array_column($columns, 'key');

    expect(array_is_list($columns))->toBeTrue();

    foreach (['branch', 'number', 'customer', 'issue_date', 'status', 'total'] as $required) {
        expect($keys)->toContain($required);
    }
});

test('linha comercial expõe catálogo ampliado doc produto cliente', function () {
    $definition = ReportCatalog::findOrFail('vendas.produtos_vendidos');
    $keys = array_column(ReportColumnRegistry::columnsFor($definition), 'key');
    $exportKeys = array_column(CommercialLineListExportColumns::definitions(), 'key');

    expect($keys)->toEqual($exportKeys)
        ->and($keys)->toContain('doc_number', 'product_sku', 'customer_name');
});

test('registry financeiro inclui colunas essenciais de títulos', function () {
    $definition = ReportCatalog::findOrFail('financeiro.contas_receber');
    $keys = array_column(ReportColumnRegistry::columnsFor($definition) ?? [], 'key');

    foreach (['partner', 'due_date', 'status', 'amount'] as $required) {
        expect($keys)->toContain($required);
    }
});

test('registry de produtos cobre campos TQL da entidade', function () {
    $definition = ReportCatalog::findOrFail('cadastros.produtos');
    $columns = ReportColumnRegistry::columnsFor($definition);
    $keys = array_column($columns, 'key');

    expect(array_is_list($columns))->toBeTrue();

    foreach (['sku', 'name', 'description', 'sale_price', 'cost_price', 'gtin', 'category'] as $required) {
        expect($keys)->toContain($required);
    }
});

test('registry de equipamentos inclui serial e produto', function () {
    $definition = ReportCatalog::findOrFail('estoque.equipamentos');
    $keys = array_column(ReportColumnRegistry::columnsFor($definition), 'key');

    foreach (['serial_number', 'product', 'status'] as $required) {
        expect($keys)->toContain($required);
    }
});

test('registry de propostas inclui colunas comerciais essenciais', function () {
    $definition = ReportCatalog::findOrFail('vendas.propostas');
    $keys = array_column(ReportColumnRegistry::columnsFor($definition), 'key');

    foreach (['number', 'customer', 'status', 'total', 'issue_date'] as $required) {
        expect($keys)->toContain($required);
    }
});
