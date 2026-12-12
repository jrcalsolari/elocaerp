<?php

use App\Support\Brazilian\BrazilianDocumentValidator;

test('valida CPF correto', function () {
    expect(BrazilianDocumentValidator::isValid('39053344705', 'pf'))->toBeTrue();
});

test('rejeita CPF inválido', function () {
    expect(BrazilianDocumentValidator::isValid('11111111111', 'pf'))->toBeFalse();
});

test('valida CNPJ correto', function () {
    expect(BrazilianDocumentValidator::isValid('11222333000181', 'pj'))->toBeTrue();
});

test('rejeita CNPJ inválido', function () {
    expect(BrazilianDocumentValidator::isValid('11222333000180', 'pj'))->toBeFalse();
});
