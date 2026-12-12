<?php

use App\Services\Activation\ActivationTaxGroupBlueprintService;

test('agrupa o mesmo perfil em regras de ICMS por UF', function () {
    $profiles = (new ActivationTaxGroupBlueprintService)->profilesFromMatrix([
        [
            'product_key' => 'sku:1',
            'occurrence_count' => 3,
            'file_ids' => ['file-sp'],
            'tax_rules' => [
                'destination_state' => 'SP',
                'icms' => ['cst' => '00', 'rate_percent' => 18],
                'ipi' => ['cst' => '99', 'rate_percent' => 0, 'classification_code' => '999'],
                'pis' => ['cst' => '01', 'rate_percent' => 0.65],
                'cofins' => ['cst' => '01', 'rate_percent' => 3],
                'ibs_cbs' => [
                    'cst_code' => '000',
                    'class_trib_code' => '000001',
                    'cbs_rate' => 0.9,
                    'ibs_state_rate' => 0.1,
                    'ibs_municipal_rate' => 0,
                ],
            ],
        ],
        [
            'product_key' => 'sku:2',
            'occurrence_count' => 1,
            'file_ids' => ['file-rj'],
            'tax_rules' => [
                'destination_state' => 'RJ',
                'icms' => ['cst' => '00', 'rate_percent' => 20],
                'ipi' => ['cst' => '99', 'rate_percent' => 0, 'classification_code' => '999'],
                'pis' => ['cst' => '01', 'rate_percent' => 0.65],
                'cofins' => ['cst' => '01', 'rate_percent' => 3],
                'ibs_cbs' => [
                    'cst_code' => '000',
                    'class_trib_code' => '000001',
                    'cbs_rate' => 0.9,
                    'ibs_state_rate' => 0.1,
                    'ibs_municipal_rate' => 0,
                ],
            ],
        ],
    ]);

    expect($profiles)->toHaveCount(1);

    $blueprint = $profiles[0]['blueprint'];
    $states = collect($blueprint['state_rules'])->keyBy('state_code');

    expect($blueprint['icms']['cst'])->toBe('00')
        ->and($blueprint['icms']['rate_percent'])->toEqual(18.0)
        ->and($blueprint['ipi']['cst'])->toBe('99')
        ->and($blueprint['ipi']['classification_code'])->toBe('999')
        ->and($blueprint['pis']['rate_percent'])->toEqual(0.65)
        ->and($blueprint['cofins']['cst'])->toBe('01')
        ->and($blueprint['ibs_cbs']['cst_code'])->toBe('000')
        ->and($blueprint['ibs_cbs']['class_trib_code'])->toBe('000001')
        ->and($blueprint['ibs_cbs']['cbs_rate'])->toEqual(0.9)
        ->and($states['SP']['rate_percent'])->toEqual(18.0)
        ->and($states['RJ']['rate_percent'])->toEqual(20.0)
        ->and($profiles[0]['occurrences'])->toBe(4);
});

test('duas alíquotas de ICMS na mesma UF viram grupos separados', function () {
    $profiles = (new ActivationTaxGroupBlueprintService)->profilesFromMatrix([
        [
            'product_key' => 'sku:1',
            'occurrence_count' => 2,
            'tax_rules' => [
                'destination_state' => 'SP',
                'icms' => ['cst' => '00', 'rate_percent' => 18],
            ],
        ],
        [
            'product_key' => 'sku:2',
            'occurrence_count' => 2,
            'tax_rules' => [
                'destination_state' => 'SP',
                'icms' => ['cst' => '00', 'rate_percent' => 12],
            ],
        ],
    ]);

    $rates = collect($profiles)
        ->map(fn (array $profile): float => (float) $profile['blueprint']['icms']['rate_percent'])
        ->sort()
        ->values()
        ->all();

    expect($profiles)->toHaveCount(2)
        ->and($rates)->toBe([12.0, 18.0]);
});
