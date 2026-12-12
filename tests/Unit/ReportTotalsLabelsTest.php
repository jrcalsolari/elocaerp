<?php

use App\Reports\Support\ReportTotalsLabels;

test('rótulos de totais do relatório ficam em português', function () {
    expect(ReportTotalsLabels::label('count'))->toBe('Registros')
        ->and(ReportTotalsLabels::label('entries'))->toBe('Entradas')
        ->and(ReportTotalsLabels::label('exits'))->toBe('Saídas')
        ->and(ReportTotalsLabels::label('balance'))->toBe('Saldo');
});
