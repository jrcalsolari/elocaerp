<?php

use App\Models\ActivationFile;
use App\Services\Activation\ActivationEmissionDashboardService;

test('gráficos de emissão usam o valor e o tipo do XML, não a classe gravada pelo match de filial', function () {
    $file = new ActivationFile;
    $file->classification = ['commercial_class' => 'purchase_candidate'];
    $file->divergences = [];

    $service = new ActivationEmissionDashboardService;
    $service->consume($file, [
        'document' => [
            'document_kind' => 'nfe',
            'model' => '55',
            'tp_nf' => '1',
            'fin_nfe' => '1',
            'issue_date' => '2026-03-02',
        ],
        'totals' => ['total' => '190.50'],
        'items' => [
            ['cfop' => '5102'],
        ],
    ]);

    $charts = $service->toArray()['charts'];

    expect($charts['by_commercial_class']['categories'])->toBe(['sale_candidate'])
        ->and($charts['by_commercial_class']['data'])->toBe([190.5])
        ->and($charts['by_kind']['data'])->toBe([190.5])
        ->and($charts['by_month']['data'])->toBe([190.5])
        ->and($charts['entrada_saida']['data'])->toBe([0.0, 190.5]);
});
