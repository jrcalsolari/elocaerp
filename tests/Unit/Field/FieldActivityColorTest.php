<?php

use App\Support\Field\FieldActivityColor;

test('normaliza hex completo e curto', function () {
    expect(FieldActivityColor::hex('#3b82f6'))->toBe('#3B82F6')
        ->and(FieldActivityColor::hex('#abc'))->toBe('#AABBCC');
});

test('converte tokens antigos para hex', function () {
    expect(FieldActivityColor::hex('blue'))->toBe('#3B82F6')
        ->and(FieldActivityColor::hex('emerald'))->toBe('#10B981')
        ->and(FieldActivityColor::hex('amber'))->toBe('#F59E0B');
});

test('fallback quando o valor é inválido', function () {
    expect(FieldActivityColor::isValid('not-a-color'))->toBeFalse()
        ->and(FieldActivityColor::hex('not-a-color'))->toBe(FieldActivityColor::DEFAULT);
});
