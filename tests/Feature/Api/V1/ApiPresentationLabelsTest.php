<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('returns erp labels for commercial document status and type', function () {
    $user = actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'active',
        'number' => 'LOC-API-LABEL',
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'subtotal' => 100,
        'total' => 100,
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/commercial-documents');

    $response->assertOk();

    $document = collect($response->json('data'))->firstWhere('number', 'LOC-API-LABEL');

    expect($document['status'])->toBe('active')
        ->and($document['status_label'])->toBe('Ativo')
        ->and($document['type'])->toBe('rental')
        ->and($document['type_label'])->toBe('Locação');
});

it('returns erp labels for product status and control mode', function () {
    $user = actingAsTenantUser();

    Product::query()->create([
        'sku' => 'API-LABEL-SKU',
        'name' => 'Produto rótulos API',
        'control_mode' => ControlMode::QuantityTracked,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => 10,
        'unit' => 'UN',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/products');

    $response->assertOk();

    $product = collect($response->json('data'))->firstWhere('sku', 'API-LABEL-SKU');

    expect($product['status'])->toBe('active')
        ->and($product['status_label'])->toBe('Ativo')
        ->and($product['control_mode'])->toBe('quantity_tracked')
        ->and($product['control_mode_label'])->toBe('Quantidade controlada')
        ->and($product)->toHaveKey('category_name');
});

it('returns erp labels for partner status and type', function () {
    $user = actingAsTenantUser();

    Partner::query()->create([
        'type' => 'pj',
        'name' => 'Parceiro rótulos API',
        'is_client' => true,
        'status' => 'active',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/partners/clients?per_page=100');

    $response->assertOk();

    $partner = collect($response->json('data'))->firstWhere('name', 'Parceiro rótulos API');

    expect($partner['status'])->toBe('active')
        ->and($partner['status_label'])->toBe('Ativo')
        ->and($partner['type'])->toBe('pj')
        ->and($partner['type_label'])->toBe('Pessoa jurídica');
});
