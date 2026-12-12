<?php

use App\Authorization\PermissionCatalog;
use App\Authorization\RoutePermissionResolver;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Product;
use App\Models\User;
use App\Services\Asset\AssetCatalogSummaryService;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('equipamento com o cliente entra no gráfico de hoje mesmo sem compromisso', function () {
    actingAsTenantUser();

    $service = app(AssetCatalogSummaryService::class);
    $before = $service->charts(Asset::query());
    $last = count($before['daily']['in_use']) - 1;
    $product = Product::query()->where('control_mode', ControlMode::Serialized)->first();

    $product->assets()->create([
        'asset_type_id' => AssetType::query()->value('id'),
        'serial_number' => 'QA-WITH-CLIENT',
        'asset_tag' => 'QA-WC',
        'status' => 'with_client',
    ]);

    $after = $service->charts(Asset::query());

    expect($after['daily']['categories'][$last])->toBe(now()->format('d/m'))
        ->and($after['daily']['in_use'][$last])->toBe($before['daily']['in_use'][$last] + 1)
        ->and($after['daily']['available'][$last])->toBe($before['daily']['available'][$last]);
});

test('usuário pode listar bens seriados de produto', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    $response = $this->get(route('products.assets.index', $product));

    $response->assertRedirect(route('products.edit', $product))
        ->assertSessionHas('product_initial_tab', 'bens');
});

test('usuário pode cadastrar bem seriado', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));

    $response = $this->post(route('products.assets.store', $product), [
        'asset_type_id' => $assetTypeId,
        'serial_number' => 'TEST-SN-999',
        'asset_tag' => 'PAT-9999',
        'status' => 'available',
    ]);

    $response->assertRedirect();
    withTenant(fn () => expect(Asset::query()->where('serial_number', 'TEST-SN-999')->exists())->toBeTrue());
});

test('produto não seriado retorna 404 na listagem de bens', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::QuantityTracked)->first());

    $this->get(route('products.assets.index', $product))->assertNotFound();
});

test('usuário pode atualizar e excluir bem seriado', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    $asset = withTenant(fn () => $product->assets()->create([
        'asset_type_id' => AssetType::query()->value('id'),
        'serial_number' => 'TEST-SN-DEL',
        'asset_tag' => 'PAT-DEL',
        'status' => 'available',
    ]));

    $this->put(route('products.assets.update', [$product, $asset]), [
        'asset_type_id' => $asset->asset_type_id,
        'serial_number' => 'TEST-SN-UPD',
        'asset_tag' => 'PAT-UPD',
    ])->assertRedirect();

    withTenant(fn () => expect($asset->fresh()->serial_number)->toBe('TEST-SN-UPD'));

    $this->delete(route('products.assets.destroy', [$product, $asset]))->assertRedirect();

    withTenant(fn () => expect(Asset::query()->whereKey($asset->id)->exists())->toBeFalse());
});

test('número de série duplicado no mesmo produto é rejeitado', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $serial = withTenant(fn () => $product->assets()->value('serial_number'));

    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.store', $product), [
            'asset_type_id' => $assetTypeId,
            'serial_number' => $serial,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('serial_number');
});

test('edição de produto seriado inclui aba de bens', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    $this->get(route('products.edit', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Products/Edit')
            ->has('assets.data'));
});

test('catálogo de equipamentos lista, resume e filtra por situação', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));

    withTenant(function () use ($product, $assetTypeId) {
        foreach ([
            ['EQ-CAT-QA-1', 'available'],
            ['EQ-CAT-QA-2', 'available'],
            ['EQ-CAT-QA-3', 'maintenance'],
        ] as [$serial, $status]) {
            Asset::query()->create([
                'product_id' => $product->id,
                'asset_type_id' => $assetTypeId,
                'serial_number' => $serial,
                'status' => $status,
            ]);
        }
    });

    $this->get(route('products.equipments.index', ['search' => 'EQ-CAT-QA']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Equipments/Index')
            ->has('summary.trends.total.series', 8)
            ->has('charts.daily.categories', 30)
            ->where('summary.total.count', 3)
            ->where('summary.available.count', 2)
            ->where('summary.maintenance.count', 1)
            ->where('highlights.alerts.0.count', 1)
            ->where('highlights.alerts.1.count', 0)
            ->where('highlights.period.0.value', '67%')
            ->where('highlights.period.3.value', '1')
            ->has('items.data', 3)
            ->where('filters.summary_card', null)
        );

    $this->get(route('products.equipments.index', [
        'search' => 'EQ-CAT-QA',
        'summary_card' => 'available',
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'available')
        ->has('items.data', 2)
    );

    $this->get(route('products.equipments.index', [
        'search' => 'EQ-CAT-QA',
        '_modal' => 'create',
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('modalProps.record', null)
        ->has('modalProps.products')
    );
});

test('variação do catálogo compara a frota com a do início do mês', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));
    $lastMonth = now()->startOfMonth()->subDay();

    withTenant(function () use ($product, $assetTypeId, $lastMonth) {
        foreach (['EQ-DELTA-1', 'EQ-DELTA-2', 'EQ-DELTA-GONE'] as $serial) {
            $asset = Asset::query()->create([
                'product_id' => $product->id,
                'asset_type_id' => $assetTypeId,
                'serial_number' => $serial,
                'status' => 'available',
            ]);
            $asset->forceFill(['created_at' => $lastMonth])->saveQuietly();
        }

        Asset::query()->where('serial_number', 'EQ-DELTA-GONE')->first()->delete();
    });

    $this->get(route('products.equipments.index', ['search' => 'EQ-DELTA-1']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.total.count', 1)
            ->where('summary.trends.total.delta', 0)
        );

    $this->get(route('products.equipments.index', ['search' => 'EQ-DELTA']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.total.count', 2)
            ->where('summary.trends.total.delta', -33.3)
        );
});

test('perfil libera a tela de equipamentos à parte dos produtos', function () {
    expect(collect(PermissionCatalog::modules())->flatMap(
        fn (array $module) => collect($module['resources'])->pluck('label'),
    )->all())->toContain('Equipamentos')
        ->and(RoutePermissionResolver::permissionFor('products.equipments.index'))->toBe('products.equipments.view')
        ->and(RoutePermissionResolver::permissionFor('products.equipments.store'))->toBe('products.equipments.create')
        ->and(RoutePermissionResolver::permissionFor('products.equipments.update'))->toBe('products.equipments.update')
        ->and(RoutePermissionResolver::permissionFor('products.equipments.destroy'))->toBe('products.equipments.delete')
        ->and(RoutePermissionResolver::permissionFor('products.equipments.bulk-destroy'))->toBe('products.equipments.delete');

    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);
    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['products.view']);

    $this->get(route('products.equipments.index'))->assertForbidden();

    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['products.equipments.view']);

    $this->get(route('products.equipments.index'))->assertOk();
    $this->post(route('products.equipments.store'), [])->assertForbidden();
});
