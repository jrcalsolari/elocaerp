<?php

use App\Models\Ncm;
use App\Services\Integrations\ReceitaWsService;
use App\Support\Cache\IntegrationCache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('consulta de CEP funciona com tenancy e cache sem tags', function () {
    actingAsTenantUser();

    Http::fake([
        'viacep.com.br/*' => Http::response([
            'logradouro' => 'Rua Teste',
            'bairro' => 'Centro',
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'complemento' => '',
        ]),
    ]);

    $this->getJson(route('api.lookup.cep', '01310100'))
        ->assertOk()
        ->assertJson([
            'zip_code' => '01310100',
            'street' => 'Rua Teste',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
});

test('consulta de CNPJ enriquece campos fiscais via natureza jurídica', function () {
    actingAsTenantUser();

    $cnpj = '33444555000166';

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Prefeitura Teste',
            'fantasia' => '',
            'natureza_juridica' => '1244 - Município',
            'inscricao_estadual' => 'ISENTO',
            'simples' => ['optante' => false],
        ]),
    ]);

    $result = withTenant(fn () => app(ReceitaWsService::class)->lookup($cnpj));

    expect($result)->not->toBeNull()
        ->and($result['ind_ie_dest'])->toBe(2)
        ->and($result['icms_taxpayer_type'])->toBe('isento')
        ->and($result['legal_nature_code'])->toBe('1244')
        ->and($result['is_public_law'])->toBeTrue()
        ->and($result['tp_ente_gov'])->toBe(4);
});

test('consulta de CNPJ identifica optante Simples Nacional', function () {
    actingAsTenantUser();

    $cnpj = '44555666000177';

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Locadora Simples LTDA',
            'natureza_juridica' => '2062 - Sociedade Empresária Limitada',
            'inscricao_estadual' => '',
            'simples' => ['optante' => true],
        ]),
    ]);

    $result = withTenant(fn () => app(ReceitaWsService::class)->lookup($cnpj));

    expect($result)->not->toBeNull()
        ->and($result['ind_ie_dest'])->toBe(9)
        ->and($result['is_simples_nacional'])->toBeTrue();
});

test('consulta de CNPJ funciona com tenancy e cache sem tags', function () {
    actingAsTenantUser();

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa Teste LTDA',
            'fantasia' => 'Empresa Teste',
            'email' => 'contato@teste.com',
            'telefone' => '11999999999',
            'cep' => '01310100',
            'logradouro' => 'Av Paulista',
            'numero' => '1000',
            'complemento' => '',
            'bairro' => 'Bela Vista',
            'municipio' => 'São Paulo',
            'uf' => 'SP',
        ]),
        'viacep.com.br/*' => Http::response([
            'logradouro' => 'Avenida Paulista',
            'bairro' => 'Bela Vista',
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'complemento' => '',
            'ibge' => '3550308',
        ]),
    ]);

    $this->getJson(route('api.lookup.cnpj', '11222333000181'))
        ->assertOk()
        ->assertJsonPath('document', '11222333000181')
        ->assertJsonPath('legal_name', 'Empresa Teste LTDA')
        ->assertJsonPath('address.ibge_code', '3550308');
});

test('consulta de CNPJ enriquece ibge do endereco via ViaCEP', function () {
    actingAsTenantUser();

    IntegrationCache::repository()->clear();

    $cnpj = '99888777000166';

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa IBGE LTDA',
            'fantasia' => '',
            'cep' => '80.730-001',
            'logradouro' => 'Rua Padre Anchieta',
            'numero' => '2285',
            'bairro' => 'Bigorrilho',
            'municipio' => 'Curitiba',
            'uf' => 'PR',
        ]),
        'viacep.com.br/ws/80730001/json/' => Http::response([
            'logradouro' => 'Rua Padre Anchieta',
            'bairro' => 'Bigorrilho',
            'localidade' => 'Curitiba',
            'uf' => 'PR',
            'ibge' => '4106902',
        ]),
    ]);

    $result = withTenant(fn () => app(ReceitaWsService::class)->lookup($cnpj));

    expect($result)->not->toBeNull()
        ->and($result['address']['zip_code'])->toBe('80730001')
        ->and($result['address']['city'])->toBe('Curitiba')
        ->and($result['address']['ibge_code'])->toBe('4106902');
});

test('consulta de CNPJ completa ibge em cache legado sem o campo', function () {
    actingAsTenantUser();

    IntegrationCache::repository()->clear();

    $cnpj = '66777888000199';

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

    $this->getJson(route('api.lookup.cnpj', $cnpj))
        ->assertOk()
        ->assertJsonPath('address.ibge_code', '3550308');
});

test('consulta de CNPJ separa telefone e telefone 2 quando ReceitaWS retorna dois números', function () {
    actingAsTenantUser();

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa Telefone LTDA',
            'fantasia' => '',
            'telefone' => '(14) 3848-9300 \/ (14) 3848-1554',
        ]),
    ]);

    $this->getJson(route('api.lookup.cnpj', '55666777000188'))
        ->assertOk()
        ->assertJsonPath('phone', '(14) 3848-9300')
        ->assertJsonPath('phone_2', '(14) 3848-1554');
});

test('consulta de CNPJ normaliza telefone combinado em cache legado', function () {
    actingAsTenantUser();

    $cnpj = '77888999000155';

    IntegrationCache::repository()->put("receitaws:{$cnpj}", [
        'document' => $cnpj,
        'legal_name' => 'Empresa Cache LTDA',
        'phone' => '(14) 3848-9300 / (14) 3848-1554',
    ], now()->addDay());

    $this->getJson(route('api.lookup.cnpj', $cnpj))
        ->assertOk()
        ->assertJsonPath('phone', '(14) 3848-9300')
        ->assertJsonPath('phone_2', '(14) 3848-1554');
});

test('lookup de ncm devolve código formatado e descrição', function () {
    actingAsTenantUser();

    $ncm = withTenant(function () {
        return Ncm::query()->firstOrCreate(
            ['code' => '84291100'],
            ['description' => 'Bulldozers e angledozers'],
        );
    });

    $response = $this->getJson(route('api.lookup.search', ['entity' => 'ncms', 'q' => '8429']));

    $response->assertOk()->assertJsonFragment([
        'id' => $ncm->id,
        'code' => '84291100',
    ]);

    $labels = collect($response->json())->pluck('label');
    expect($labels->contains(fn ($label) => str_contains((string) $label, '8429.11.00')))->toBeTrue();
});
