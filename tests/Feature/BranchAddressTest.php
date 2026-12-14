<?php

use App\Models\Branch;
use App\Support\Cache\IntegrationCache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    IntegrationCache::repository()->forget('viacep:18690073');
    Http::fake([
        'viacep.com.br/*' => Http::response([
            'cep' => '18690-073',
            'logradouro' => 'Rua Teste',
            'bairro' => 'Centro',
            'localidade' => 'Itatinga',
            'uf' => 'SP',
            'ibge' => '3523503',
        ]),
    ]);
    actingAsTenantUser();
});

function branchWithAddress(): Branch
{
    return withTenant(fn () => Branch::query()->create([
        'name' => 'Filial endereço '.uniqid(),
        'active' => true,
        'is_main' => false,
        'address' => ['zip_code' => '01001000', 'street' => 'Praça da Sé', 'number' => '100', 'city' => 'São Paulo', 'state' => 'SP'],
        'ibge_code' => '3550308',
    ]));
}

test('troca só do CEP completa o endereço e o código IBGE pelo CEP, sem apagar o número', function () {
    $branch = branchWithAddress();

    $this->put(route('branches.update', $branch), ['address' => ['zip_code' => '18690-073', 'street' => null, 'city' => null, 'state' => null]])
        ->assertSessionHasNoErrors();

    $fresh = withTenant(fn () => $branch->fresh());

    expect($fresh->ibge_code)->toBe('3523503')
        ->and($fresh->address['city'])->toBe('Itatinga')
        ->and($fresh->address['state'])->toBe('SP')
        ->and($fresh->address['number'])->toBe('100')
        ->and($fresh->address['ibge_code'])->toBe('3523503');
});

test('código IBGE informado pelo usuário prevalece sobre o do CEP', function () {
    $branch = branchWithAddress();

    $this->put(route('branches.update', $branch), ['address' => ['zip_code' => '18690073'], 'ibge_code' => '3500000'])
        ->assertSessionHasNoErrors();

    expect(withTenant(fn () => $branch->fresh()->ibge_code))->toBe('3500000');
});

test('UF do endereço com mais de duas letras é recusada', function () {
    $branch = branchWithAddress();

    $this->put(route('branches.update', $branch), ['address' => ['state' => 'São Paulo']])
        ->assertSessionHasErrors('address.state');
});
