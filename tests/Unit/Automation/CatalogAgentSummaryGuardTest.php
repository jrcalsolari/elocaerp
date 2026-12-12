<?php

declare(strict_types=1);

use App\Support\Automation\CatalogAgentFactResult;
use App\Support\Automation\CatalogAgentSummaryGuard;

it('substitui resumo evasivo pelos fatos do sistema', function () {
    $facts = new CatalogAgentFactResult(
        2,
        [['number' => 'CH-1'], ['number' => 'CH-2']],
        '2 chamados parados. Ex.: CH-1, CH-2.',
        ['CH-1', 'CH-2'],
    );

    $guarded = CatalogAgentSummaryGuard::apply(
        'Encontrei chamados abertos. Não foi possível identificar especificamente quais.',
        $facts,
    );

    expect($guarded)->toBe($facts->summaryText);
});

it('substitui resumo que omite identificadores quando há vários itens', function () {
    $facts = new CatalogAgentFactResult(
        3,
        [],
        'Financeiro: 1 título. Chamados: CH-A, CH-B.',
        ['Título A', 'CH-A', 'CH-B'],
    );

    $guarded = CatalogAgentSummaryGuard::apply('Financeiro: título vencido Título A.', $facts);

    expect($guarded)->toBe($facts->summaryText);
});

it('preserva resumo que cita identificador quando count maior que zero', function () {
    $facts = new CatalogAgentFactResult(
        1,
        [['number' => 'CH-99']],
        '1 chamado parado. Ex.: CH-99.',
        ['CH-99'],
    );

    $guarded = CatalogAgentSummaryGuard::apply('Priorize o chamado CH-99 hoje.', $facts);

    expect($guarded)->toBe('Priorize o chamado CH-99 hoje.');
});
