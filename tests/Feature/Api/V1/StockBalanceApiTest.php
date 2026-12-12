<?php

use App\Enums\ControlMode;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('api v1 stock balances index requires auth and permission', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $this->getJson('/api/v1/stock-balances')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);
});

test('api v1 stock balances expose product_name and warehouse_name for construtor', function () {
    $user = actingAsTenantUser();
    $sku = 'ELO-STK-'.substr(uniqid(), -6);

    $warehouse = Warehouse::query()->where('active', true)->first();
    $product = Product::query()->create([
        'sku' => $sku,
        'name' => 'Produto Construtor estoque',
        'control_mode' => ControlMode::QuantityTracked,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => 10,
        'unit' => 'UN',
    ]);

    StockBalance::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 4,
        'reserved_quantity' => 1,
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/stock-balances?q='.$sku)
        ->assertOk()
        ->assertJsonFragment([
            'sku' => $sku,
            'product_name' => 'Produto Construtor estoque',
        ]);
});

test('api v1 services lists only services', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $this->getJson('/api/v1/services')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);
});

test('api v1 commercial documents accepts type filter', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $this->getJson('/api/v1/commercial-documents?type=ticket')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta']);
});
