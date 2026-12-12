<?php

use App\Reports\ReportCatalog;
use App\Reports\Support\ReportFooterTotals;

test('chamados exibe apenas contagem no rodapé', function () {
    $definition = ReportCatalog::findOrFail('atendimentos.chamados');

    $filtered = ReportFooterTotals::filter($definition, [
        'count' => 6,
        'total_value' => '0,00',
        'total_cost' => '0,00',
        'total_profit' => '0,00',
    ]);

    expect($filtered)->toBe(['count' => 6]);
});

test('orçamentos exibe registros e valor sem custo ou lucro', function () {
    $definition = ReportCatalog::findOrFail('vendas.orcamentos');

    $filtered = ReportFooterTotals::filter($definition, [
        'count' => 25,
        'total_value' => '10.000,00',
        'total_cost' => '1.000,00',
        'total_profit' => '9.000,00',
    ]);

    expect($filtered)->toBe([
        'count' => 25,
        'total_value' => '10.000,00',
    ]);
});

test('vendas exibe valor custo e lucro', function () {
    $definition = ReportCatalog::findOrFail('vendas.vendas');

    $filtered = ReportFooterTotals::filter($definition, [
        'count' => 10,
        'total_value' => '5.000,00',
        'total_cost' => '2.000,00',
        'total_profit' => '3.000,00',
    ]);

    expect($filtered)->toHaveKeys(['count', 'total_value', 'total_cost', 'total_profit']);
});

test('cadastros exibe apenas registros', function () {
    $definition = ReportCatalog::findOrFail('cadastros.clientes');

    $filtered = ReportFooterTotals::filter($definition, [
        'count' => 100,
        'total_value' => '99,00',
    ]);

    expect($filtered)->toBe(['count' => 100]);
});

test('extrato financeiro exibe entradas saídas e saldo', function () {
    $definition = ReportCatalog::findOrFail('financeiro.extrato');

    $filtered = ReportFooterTotals::filter($definition, [
        'count' => 20,
        'entries' => '1.000,00',
        'exits' => '400,00',
        'balance' => '600,00',
        'total_amount' => '999,00',
    ]);

    expect($filtered)->toHaveKeys(['count', 'entries', 'exits', 'balance'])
        ->and($filtered)->not->toHaveKey('total_amount');
});
