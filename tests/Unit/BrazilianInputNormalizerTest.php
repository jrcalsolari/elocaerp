<?php

use App\Support\Brazilian\BrazilianInputNormalizer;

test('normaliza documento cpf e cnpj mascarados', function () {
    expect(BrazilianInputNormalizer::normalizeDocument('123.456.789-09', 'pf'))->toBe('12345678909')
        ->and(BrazilianInputNormalizer::normalizeDocument('12.345.678/0001-99', 'pj'))->toBe('12345678000199');
});

test('normaliza cep telefone e endereço aninhado no payload de parceiro', function () {
    $normalized = BrazilianInputNormalizer::normalizePartnerPayload([
        'type' => 'pj',
        'document' => '12.345.678/0001-99',
        'phone' => '(11) 99999-0000',
        'phone_2' => '(11) 3333-4444',
        'addresses' => [[
            'zip_code' => '09195-110',
            'state' => 'sp',
        ]],
        'contacts' => [[
            'name' => 'Contato',
            'phone' => '(11) 98888-7777',
        ]],
    ]);

    expect($normalized['document'])->toBe('12345678000199')
        ->and($normalized['phone'])->toBe('11999990000')
        ->and($normalized['phone_2'])->toBe('1133334444')
        ->and($normalized['addresses'][0]['zip_code'])->toBe('09195110')
        ->and($normalized['addresses'][0]['state'])->toBe('SP')
        ->and($normalized['contacts'][0]['phone'])->toBe('11988887777');
});

test('formata documento cep e telefone para exibição', function () {
    expect(BrazilianInputNormalizer::formatDocument('12345678909'))->toBe('123.456.789-09')
        ->and(BrazilianInputNormalizer::formatDocument('12345678000199', 'pj'))->toBe('12.345.678/0001-99')
        ->and(BrazilianInputNormalizer::formatCep('09195110'))->toBe('09195-110')
        ->and(BrazilianInputNormalizer::formatPhone('11999990000'))->toBe('(11) 99999-0000');
});

test('formatForPreview centraliza máscaras de campos brasileiros', function () {
    expect(BrazilianInputNormalizer::formatForPreview('document', '01025714000117', 'pj'))
        ->toBe('01.025.714/0001-17')
        ->and(BrazilianInputNormalizer::formatForPreview('phone', '11999990000'))
        ->toBe('(11) 99999-0000')
        ->and(BrazilianInputNormalizer::formatForPreview('zip_code', '09195110'))
        ->toBe('09195-110')
        ->and(BrazilianInputNormalizer::formatForPreview('name', 'ACME'))->toBeNull();
});
