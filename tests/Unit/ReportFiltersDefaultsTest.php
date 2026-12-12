<?php

use App\Reports\ReportCatalog;
use App\Reports\Support\ReportFilters;

test('applyDefaults preenche período do mês atual em relatórios tabulares', function () {
    $definition = ReportCatalog::findOrFail('vendas.vendas');
    $filters = [];

    ReportFilters::applyDefaults($definition, $filters);

    expect($filters['date_from'])->toBe(now()->startOfMonth()->toDateString())
        ->and($filters['date_to'])->toBe(now()->endOfMonth()->toDateString());
});

test('applyDefaults preenche mês atual em aniversariantes', function () {
    $definition = ReportCatalog::findOrFail('cadastros.aniversariantes');
    $filters = [];

    ReportFilters::applyDefaults($definition, $filters);

    expect($filters['birth_month'])->toBe((string) now()->month);
});

test('applyDefaults não impõe período em cadastros sem preset de data', function () {
    $definition = ReportCatalog::findOrFail('cadastros.clientes');
    $filters = [];

    ReportFilters::applyDefaults($definition, $filters);

    expect($filters)->not->toHaveKey('date_from')
        ->and($filters)->not->toHaveKey('date_to');
});
