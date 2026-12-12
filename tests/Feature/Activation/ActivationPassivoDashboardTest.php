<?php

use App\Services\Activation\ActivationPassivoDashboardService;

test('passivo dashboard agrega severidade e icms', function () {
    $report = [
        'findings' => [
            ['source' => 'xml_intrinsic', 'severity' => 'high'],
            ['source' => 'tax_engine', 'severity' => 'medium'],
        ],
        'stats' => ['high' => 1, 'medium' => 1],
        'emission_dashboard' => ['note_count' => 10],
    ];

    $passivo = app(ActivationPassivoDashboardService::class)->fromReport($report, [
        'prejuizo_estimado' => '150.00',
        'delta' => '150.00',
    ]);

    expect($passivo['findings_total'])->toBe(2)
        ->and($passivo['passivo_sombra'])->toBe('150.00')
        ->and($passivo['by_severity']['high'])->toBe(1);
});
