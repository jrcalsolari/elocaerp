<?php

use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('lookup de parceiros retorna flags de papel para command palette', function () {
    actingAsTenantUser();

    $response = $this->getJson(route('api.lookup.search', ['entity' => 'partners', 'q' => 'Silva']));

    $response->assertOk();

    $client = collect($response->json())->first(fn (array $row) => str_contains($row['label'], 'Silva Locações'));

    expect($client)->not->toBeNull()
        ->and($client)->toHaveKeys([
            'id',
            'label',
            'is_lead',
            'is_client',
            'is_supplier',
            'is_carrier',
            'is_representative',
            'is_employee',
        ])
        ->and($client['is_client'])->toBeTrue();
});

test('lookup de produtos retorna is_service para command palette', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('is_service', false)->firstOrFail());
    $service = withTenant(fn () => Product::query()->where('is_service', true)->firstOrFail());

    $productResponse = $this->getJson(route('api.lookup.search', [
        'entity' => 'products',
        'q' => substr((string) $product->name, 0, 6),
    ]))->assertOk()->json();

    $serviceResponse = $this->getJson(route('api.lookup.search', [
        'entity' => 'products',
        'q' => substr((string) $service->name, 0, 6),
    ]))->assertOk()->json();

    $productRow = collect($productResponse)->firstWhere('id', $product->id);
    $serviceRow = collect($serviceResponse)->firstWhere('id', $service->id);

    expect($productRow)->not->toBeNull()
        ->and($productRow['is_service'])->toBeFalse()
        ->and($serviceRow)->not->toBeNull()
        ->and($serviceRow['is_service'])->toBeTrue();
});

test('lookup de fornecedor inclui is_supplier', function () {
    actingAsTenantUser();

    $response = $this->getJson(route('api.lookup.search', ['entity' => 'partners', 'q' => 'TechRent']));

    $response->assertOk();

    $supplier = collect($response->json())->first(fn (array $row) => str_contains($row['label'], 'TechRent'));

    expect($supplier)->not->toBeNull()
        ->and($supplier['is_supplier'])->toBeTrue()
        ->and($supplier['is_client'])->toBeTrue();
});

test('lookup de parceiros encontra cnpj sem mascara', function () {
    actingAsTenantUser();

    withTenant(function () {
        Partner::query()->updateOrCreate(
            ['document_digits' => '12345678000199'],
            [
                'type' => 'pj',
                'name' => 'Busca CNPJ Palette',
                'document' => '12.345.678/0001-99',
                'is_client' => true,
                'status' => 'active',
            ],
        );
    });

    $response = $this->getJson(route('api.lookup.search', [
        'entity' => 'partners',
        'q' => '12345678000199',
    ]));

    $response->assertOk();

    expect(collect($response->json())->contains(fn (array $row) => str_contains($row['label'], 'Busca CNPJ Palette')))
        ->toBeTrue();
});

test('lookup de clientes do chamado lista somente is_client', function () {
    actingAsTenantUser();

    [$client, $representative, $supplier] = withTenant(function () {
        $client = Partner::query()->create([
            'type' => 'pf',
            'name' => 'Marcos Cliente QA',
            'status' => 'active',
            'is_client' => true,
        ]);
        $representative = Partner::query()->create([
            'type' => 'pf',
            'name' => 'Marcos Representante QA',
            'status' => 'active',
            'is_representative' => true,
            'is_client' => false,
        ]);
        $supplier = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Marcos Fornecedor QA',
            'status' => 'active',
            'is_supplier' => true,
            'is_client' => false,
        ]);

        return [$client, $representative, $supplier];
    });

    $clients = $this->getJson(route('api.lookup.search', ['entity' => 'clients', 'q' => 'Marcos']))
        ->assertOk()
        ->json();

    $clientIds = collect($clients)->pluck('id')->map(fn ($id) => (string) $id);

    expect($clientIds)->toContain((string) $client->id)
        ->and($clientIds)->not->toContain((string) $representative->id)
        ->and($clientIds)->not->toContain((string) $supplier->id);

    $allPartners = $this->getJson(route('api.lookup.search', ['entity' => 'partners', 'q' => 'Marcos']))
        ->assertOk()
        ->json();

    $partnerIds = collect($allPartners)->pluck('id')->map(fn ($id) => (string) $id);

    expect($partnerIds)->toContain((string) $client->id)
        ->and($partnerIds)->toContain((string) $representative->id)
        ->and($partnerIds)->toContain((string) $supplier->id);
});

test('lookup de parceiros encontra cnpj parcial sem mascara', function () {
    actingAsTenantUser();

    $response = $this->getJson(route('api.lookup.search', [
        'entity' => 'partners',
        'q' => '987654320001',
    ]));

    $response->assertOk();

    expect(collect($response->json())->contains(fn (array $row) => str_contains($row['label'], 'TechRent')))
        ->toBeTrue();
});
