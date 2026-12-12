<?php

use App\Services\Integrations\ReceitaWsService;
use App\Support\Cache\IntegrationCache;
use Illuminate\Support\Facades\Http;

test('consulta de cnpj enriquece ibge do endereco via viacep', function () {
    IntegrationCache::repository()->clear();

    $cnpj = '11222333000181';

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa IBGE LTDA',
            'fantasia' => '',
            'cep' => '01310-100',
            'logradouro' => 'Av Paulista',
            'numero' => '1000',
            'bairro' => 'Bela Vista',
            'municipio' => 'São Paulo',
            'uf' => 'SP',
        ]),
        'viacep.com.br/*' => Http::response([
            'logradouro' => 'Avenida Paulista',
            'bairro' => 'Bela Vista',
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'ibge' => '3550308',
        ]),
    ]);

    $result = app(ReceitaWsService::class)->lookup($cnpj);

    expect($result)->not->toBeNull()
        ->and($result['address']['zip_code'])->toBe('01310100')
        ->and($result['address']['ibge_code'])->toBe('3550308');
});

test('consulta de cnpj completa ibge em cache legado sem o campo', function () {
    IntegrationCache::repository()->clear();

    $cnpj = '22333444000192';

    IntegrationCache::repository()->put("receitaws:{$cnpj}", [
        'document' => $cnpj,
        'legal_name' => 'Empresa Cache IBGE LTDA',
        'address' => [
            'zip_code' => '01310100',
            'street' => 'Av Paulista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ],
    ], now()->addDay());

    Http::fake([
        'viacep.com.br/*' => Http::response([
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'ibge' => '3550308',
        ]),
    ]);

    $result = app(ReceitaWsService::class)->lookup($cnpj);

    expect($result['address']['ibge_code'])->toBe('3550308');
});

test('consulta de cnpj nao chama viacep quando ibge ja existe', function () {
    IntegrationCache::repository()->clear();

    $cnpj = '33444555000103';

    IntegrationCache::repository()->put("receitaws:{$cnpj}", [
        'document' => $cnpj,
        'legal_name' => 'Empresa Com IBGE LTDA',
        'address' => [
            'zip_code' => '01310100',
            'ibge_code' => '3550308',
        ],
    ], now()->addDay());

    Http::fake();

    $result = app(ReceitaWsService::class)->lookup($cnpj);

    expect($result['address']['ibge_code'])->toBe('3550308');
    Http::assertNothingSent();
});
