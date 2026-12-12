<?php

use App\Support\Activation\ActivationFiscalAnalysisReportPreserver;

test('preserva blocos de diagnóstico ao mesclar relatório fiscal', function () {
    $existing = [
        'item_analytics' => ['top' => ['products' => [['label' => 'A']]]],
        'emission_dashboard' => ['note_count' => 3],
        'status' => 'completed',
        'findings' => [['code' => 'old']],
    ];

    $merged = ActivationFiscalAnalysisReportPreserver::mergePreservingDiagnosticBlocks([
        'status' => 'running',
        'findings' => [],
    ], $existing);

    expect($merged['item_analytics']['top']['products'][0]['label'])->toBe('A')
        ->and($merged['emission_dashboard']['note_count'])->toBe(3)
        ->and($merged['status'])->toBe('running')
        ->and($merged['findings'])->toBe([]);
});
