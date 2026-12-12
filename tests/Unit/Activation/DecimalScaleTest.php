<?php

use App\Services\Activation\ActivationNfeNormalizer;
use App\Support\Activation\DecimalScale;
use App\Support\Activation\LegacyParserDecimal;

test('DecimalScale rejeita float', function () {
    DecimalScale::money(1.23);
})->throws(InvalidArgumentException::class);

test('LegacyParserDecimal converte saída legada sem manter float no contrato', function () {
    $money = LegacyParserDecimal::money(1954.33);

    expect($money)->toBe('1954.33')
        ->and(DecimalScale::money($money))->toBe('1954.33');
});

test('parser Gedore normalizado não usa float nos totais', function () {
    $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
    $normalized = app(ActivationNfeNormalizer::class)->normalize($xml);

    expect($normalized['totals']['total'])->toBe('1954.33')
        ->and($normalized['items'][0]['quantity'])->toBe('2.0000');
});
