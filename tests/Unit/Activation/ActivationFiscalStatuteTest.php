<?php

use App\Services\Activation\ActivationOfficialNcmMatcher;
use App\Services\Activation\ActivationTaxStatuteReview;

test('NCM extinto é trocado pelo código vigente da mesma posição e da mesma mercadoria', function () {
    $suggestion = (new ActivationOfficialNcmMatcher)->suggest('25232900', ['CIMENTO PORTLAND COMUM'], [
        ['code' => '25232910', 'description' => 'Cimento Portland comum'],
        ['code' => '25232990', 'description' => 'Outros cimentos'],
        ['code' => '25059000', 'description' => 'Outras areias naturais'],
    ]);

    expect($suggestion['suggested_code'] ?? null)->toBe('25232910')
        ->and($suggestion['evidence'] ?? '')->toContain('25232910');
});

test('subposição com um único item vigente herda o NCM extinto', function () {
    $suggestion = (new ActivationOfficialNcmMatcher)->suggest('65061010', ['CAPACETE DE SEGURANCA'], [
        ['code' => '65061000', 'description' => 'Capacetes e artigos de uso semelhante, de proteção'],
        ['code' => '65069100', 'description' => 'De borracha ou de plástico'],
    ]);

    expect($suggestion['suggested_code'] ?? null)->toBe('65061000');
});

test('NCM vigente não é substituído e código ambíguo não vira chute', function () {
    $matcher = new ActivationOfficialNcmMatcher;
    $catalog = [
        ['code' => '25232910', 'description' => 'Cimento Portland comum'],
        ['code' => '25232990', 'description' => 'Outros cimentos hidraulicos'],
    ];

    expect($matcher->suggest('25232100', ['PRODUTO GENERICO'], $catalog))->toBeNull();
});

test('Simples com CST 00 vira CSOSN e IBS usa o calendário oficial', function () {
    $hint = (new ActivationTaxStatuteReview)->withCatalogs([
        'calendars' => [
            2026 => ['cbs' => 0.9, 'ibs_state' => 0.1, 'ibs_municipal' => 0.0],
        ],
    ])->apply([
        'icms' => ['cst' => '00', 'rate_percent' => 18.0],
        'pis' => ['cst' => '06', 'rate_percent' => 1.65, 'calculation_type' => 'percentual'],
        'ibs_cbs' => [
            'cst_code' => '000',
            'tax_classification' => '000',
            'class_trib_code' => '000001',
            'cbs_rate' => 1.5,
            'ibs_state_rate' => 0.5,
            'ibs_municipal_rate' => 0.2,
        ],
    ], ['crt' => '1', 'year' => 2026]);

    expect($hint['icms']['cst'])->toBe('102')
        ->and($hint['pis']['rate_percent'])->toEqual(0.0)
        ->and($hint['ibs_cbs']['cbs_rate'])->toEqual(0.9)
        ->and($hint['ibs_cbs']['ibs_state_rate'])->toEqual(0.1)
        ->and($hint['ibs_cbs']['ibs_municipal_rate'])->toEqual(0.0)
        ->and($hint['review_notes'])->not->toBeEmpty();
});

test('par IBS/CBS inexistente e CST de PIS inventado saem do grupo', function () {
    $hint = (new ActivationTaxStatuteReview)->withCatalogs([])->apply([
        'icms' => ['cst' => '00', 'rate_percent' => 18.0],
        'pis' => ['cst' => '77', 'rate_percent' => 0.65],
        'ibs_cbs' => [
            'cst_code' => '999',
            'class_trib_code' => '999999',
            'cbs_rate' => 0.9,
        ],
    ], ['crt' => '3', 'year' => 2026]);

    expect($hint)->not->toHaveKey('pis')
        ->and($hint)->not->toHaveKey('ibs_cbs')
        ->and($hint['icms']['cst'])->toBe('00');
});
