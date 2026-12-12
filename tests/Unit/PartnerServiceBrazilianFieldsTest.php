<?php

use App\Enums\PartnerType;
use App\Services\Partner\PartnerService;
use App\Support\Brazilian\BrazilianInputNormalizer;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

test('prepareForStorage mantém birth_date quando type vem como enum PartnerType', function () {
    $service = app(PartnerService::class);

    $prepared = $service->prepareForStorage([
        'type' => PartnerType::Pf,
        'birth_date' => '1990-05-15',
    ]);

    expect($prepared['birth_date'])->toBe('1990-05-15');
});

test('prepareForStorage não zera birth_date quando type não veio no payload de update', function () {
    $service = app(PartnerService::class);

    $prepared = $service->prepareForStorage([
        'birth_date' => '1990-05-15',
        'name' => 'Atualizado',
    ]);

    expect($prepared['birth_date'])->toBe('1990-05-15');
});

test('prepareForStorage zera birth_date ao mudar type para pj', function () {
    $service = app(PartnerService::class);

    $prepared = $service->prepareForStorage([
        'type' => PartnerType::Pj,
        'birth_date' => '1990-05-15',
    ]);

    expect($prepared['birth_date'])->toBeNull();
});

test('formatPartnerPayloadForStorage aplica máscara em documento telefone e cep', function () {
    $formatted = BrazilianInputNormalizer::formatPartnerPayloadForStorage([
        'type' => 'pj',
        'document' => '01025714000117',
        'phone' => '11999990000',
        'contacts' => [[
            'name' => 'Contato',
            'phone' => '11988887777',
        ]],
        'addresses' => [[
            'zip_code' => '09195110',
            'state' => 'sp',
        ]],
    ]);

    expect($formatted['document'])->toBe('01.025.714/0001-17')
        ->and($formatted['phone'])->toBe('(11) 99999-0000')
        ->and($formatted['contacts'][0]['phone'])->toBe('(11) 98888-7777')
        ->and($formatted['addresses'][0]['zip_code'])->toBe('09195-110')
        ->and($formatted['addresses'][0]['state'])->toBe('SP');
});

test('formatPartnerPayloadForStorage normaliza aliases comuns do agente de voz', function () {
    $formatted = BrazilianInputNormalizer::formatPartnerPayloadForStorage([
        'legal_name' => 'Karina Francisleine Biazon',
        'fantasy_name' => 'JC Sistemas',
        'document' => '27941003000186',
        'is_client' => true,
        'addresses' => [
            ['type' => 'main', 'street' => 'Rua A', 'number' => '93', 'city' => 'Itatinga', 'state' => 'SP', 'zip_code' => '18690000'],
            ['type' => 'billing', 'street' => 'Rua B', 'number' => '111', 'city' => 'Santo André', 'state' => 'SP', 'zip_code' => '09195110'],
        ],
    ]);

    expect($formatted['type'])->toBe('pj')
        ->and($formatted['name'])->toBe('Karina Francisleine Biazon')
        ->and($formatted['trade_name'])->toBe('JC Sistemas')
        ->and($formatted['addresses'][0]['type'])->toBe('Principal')
        ->and($formatted['addresses'][1]['type'])->toBe('Cobrança');
});

test('normalizePartnerPayload ainda extrai dígitos para comparações internas', function () {
    $normalized = BrazilianInputNormalizer::normalizePartnerPayload([
        'type' => 'pj',
        'document' => '01.025.714/0001-17',
        'phone' => '(11) 99999-0000',
    ]);

    expect($normalized['document'])->toBe('01025714000117')
        ->and($normalized['phone'])->toBe('11999990000');
});

test('documentsMatch compara cpf cnpj com ou sem máscara', function () {
    expect(BrazilianInputNormalizer::documentsMatch('01.025.714/0001-17', '01025714000117'))->toBeTrue()
        ->and(BrazilianInputNormalizer::documentsMatch('123.456.789-09', '12345678909'))->toBeTrue()
        ->and(BrazilianInputNormalizer::documentsMatch('123.456.789-09', '98765432100'))->toBeFalse();
});

test('partner service create persiste campos brasileiros com máscara no banco', function () {
    actingAsTenantUser();

    $service = app(PartnerService::class);

    $partner = $service->create([
        'type' => 'pj',
        'name' => 'Persistência Máscara LTDA',
        'legal_name' => 'Persistência Máscara LTDA',
        'document' => '01025714000117',
        'phone' => '11977776666',
        'is_client' => true,
        'status' => 'active',
        'contacts' => [[
            'name' => 'Contato IA',
            'phone' => '11988887777',
        ]],
        'addresses' => [[
            'type' => 'Principal',
            'is_primary' => true,
            'zip_code' => '09195110',
            'street' => 'Rua Teste',
            'city' => 'Santo André',
            'state' => 'SP',
        ]],
    ]);

    $partner->refresh()->load(['contacts', 'addresses']);

    expect($partner->document)->toBe('01.025.714/0001-17')
        ->and($partner->phone)->toBe('(11) 97777-6666')
        ->and($partner->contacts->first()->phone)->toBe('(11) 98888-7777')
        ->and($partner->addresses->first()->zip_code)->toBe('09195-110');
});
