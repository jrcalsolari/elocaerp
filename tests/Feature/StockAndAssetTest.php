<?php

use App\Enums\ControlMode;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Stock\StockLedger;
use App\Services\Stock\StockService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('busca de posição de estoque filtra por sku e retorna vazio sem match', function () {
    actingAsTenantUser();

    $sku = 'QA-STK-'.substr(uniqid(), -8);

    withTenant(function () use ($sku) {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => $sku,
            'name' => 'Produto busca QA estoque',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 7,
            'reserved_quantity' => 0,
        ]);
    });

    $this->get(route('stock.index', ['search' => 'ZZZ-QA-EMPTY']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Index')
            ->where('filters.search', 'ZZZ-QA-EMPTY')
            ->where('balances.total', 0)
            ->has('balances.data', 0)
        );

    $this->get(route('stock.index', ['search' => $sku]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('balances.total', fn ($total) => $total >= 1)
            ->where('balances.data', fn ($rows) => collect($rows)->every(
                fn ($row) => str_contains(mb_strtolower((string) ($row['product']['sku'] ?? '')), mb_strtolower($sku))
                    || str_contains(mb_strtolower((string) ($row['product']['name'] ?? '')), mb_strtolower($sku))
            ))
        );
});

test('posição de estoque não lista saldo de serviço', function () {
    actingAsTenantUser();

    $sku = 'QA-SRV-'.substr(uniqid(), -8);

    withTenant(function () use ($sku) {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => $sku,
            'name' => 'Serviço sem estoque QA',
            'control_mode' => ControlMode::Service,
            'is_service' => true,
            'sale_enabled' => true,
            'tracks_stock' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 6,
            'reserved_quantity' => 0,
        ]);
    });

    $this->get(route('stock.index', ['search' => $sku]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('balances.total', 0)
            ->where('products', fn ($products) => collect($products)->doesntContain(
                fn ($product) => ($product['sku'] ?? null) === $sku,
            ))
        );
});

test('listagem de transferências exibe movimentações reais quando existem', function () {
    actingAsTenantUser();

    $productId = withTenant(function () {
        $from = Warehouse::query()->where('active', true)->orderBy('name')->first();
        $to = Warehouse::query()->where('active', true)->where('id', '!=', $from?->id)->first();

        expect($from)->not->toBeNull();

        if ($to === null) {
            $to = Warehouse::query()->create([
                'branch_id' => $from->branch_id,
                'name' => 'Depósito destino QA',
                'code' => 'QA-DST',
                'active' => true,
            ]);
        }

        $product = Product::query()->create([
            'sku' => 'QA-TRF-'.substr(uniqid(), -8),
            'name' => 'Produto transferência QA',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 15,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $from->id],
            ['quantity' => 50, 'reserved_quantity' => 0],
        );

        app(StockService::class)->transfer($product, $from, $to, 2, 'QA listagem transferências');

        return $product->id;
    });

    $this->get(route('stock.transfers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Transfers/Index')
            ->where('transfers.total', fn ($total) => $total >= 1)
            ->where('transfers.data', fn ($rows) => collect($rows)->contains(
                fn ($row) => ($row['product']['id'] ?? null) === $productId
                    && ($row['type'] ?? null) === StockMovementType::TransferOut->value
            ))
        );
});

test('usuário autenticado pode listar movimentações de estoque', function () {
    actingAsTenantUser();

    $response = $this->get(route('stock.movements.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Stock/Movements/Index'));
});

test('posição de estoque expõe reservado, disponível e chips de depósito', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => 'QA-AVL-'.substr(uniqid(), -8),
            'name' => 'Produto disponível QA estoque',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 10, 'reserved_quantity' => 3],
        );

        return [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
        ];
    });

    $this->get(route('stock.index', ['search' => 'QA-AVL-']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Index')
            ->has('warehouseSummaries')
            ->where('balances.data', function ($rows) use ($payload) {
                $row = collect($rows)->first(
                    fn ($item) => (string) ($item['product']['id'] ?? $item['product_id'] ?? '') === (string) $payload['product_id'],
                );

                if ($row === null) {
                    return false;
                }

                return (float) ($row['reserved_quantity'] ?? 0) === 3.0
                    && (float) ($row['available'] ?? -1) === 7.0
                    && (float) ($row['quantity'] ?? 0) === 10.0;
            })
            ->where('warehouseSummaries', fn ($summaries) => collect($summaries)->contains(
                fn ($item) => (string) ($item['warehouse_id'] ?? '') === (string) $payload['warehouse_id']
                    && (float) ($item['available'] ?? -1) >= 7.0
            )));

    $this->get(route('stock.index', ['tql' => 'warehouse = "'.$payload['warehouse_id'].'"']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tql', 'warehouse = "'.$payload['warehouse_id'].'"')
            ->where('balances.data', fn ($rows) => collect($rows)->every(
                fn ($row) => (string) ($row['warehouse']['id'] ?? $row['warehouse_id'] ?? '') === (string) $payload['warehouse_id']
            )));
});

test('movimentações aceitam tql de produto e depósito', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => 'QA-MOV-'.substr(uniqid(), -8),
            'name' => 'Produto movimentação TQL',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 8, 'reserved_quantity' => 0],
        );

        app(StockService::class)->adjust($product, $warehouse, 2, 'QA tql movimentações', null, 'in');

        return [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
        ];
    });

    $tql = 'product = "'.$payload['product_id'].'" AND warehouse = "'.$payload['warehouse_id'].'"';

    $this->get(route('stock.movements.index', ['tql' => $tql]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Movements/Index')
            ->where('filters.tql', $tql)
            ->where('movements.total', fn ($total) => $total >= 1)
            ->where('movements.data', fn ($rows) => collect($rows)->every(
                fn ($row) => (string) ($row['product']['id'] ?? $row['product_id'] ?? '') === (string) $payload['product_id']
                    && (string) ($row['warehouse']['id'] ?? $row['warehouse_id'] ?? '') === (string) $payload['warehouse_id']
            )));
});

test('posição de estoque devolve movimentações do saldo na própria listagem', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->limit(2)->get();
        expect($warehouses)->not->toBeEmpty();

        $warehouse = $warehouses->first();
        $otherWarehouse = $warehouses->count() > 1 ? $warehouses->last() : $warehouse;

        $product = Product::query()->create([
            'sku' => 'QA-POS-'.substr(uniqid(), -8),
            'name' => 'Produto modal movimentações',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 4, 'reserved_quantity' => 0],
        );

        app(StockService::class)->adjust($product, $warehouse, 3, 'QA modal saldo', null, 'in');

        if ((string) $otherWarehouse->id !== (string) $warehouse->id) {
            app(StockService::class)->adjust($product, $otherWarehouse, 1, 'QA outro depósito', null, 'in');
        }

        return [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'other_warehouse_id' => $otherWarehouse->id,
        ];
    });

    $this->get(route('stock.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('positionMovements', null));

    $this->get(route('stock.index', [
        'movement_product' => $payload['product_id'],
        'movement_warehouse' => $payload['warehouse_id'],
        'movement_page' => 1,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Index')
            ->has('balances.data')
            ->where('positionMovements.product_id', $payload['product_id'])
            ->where('positionMovements.warehouse_id', $payload['warehouse_id'])
            ->where('positionMovements.movements.total', fn ($total) => $total >= 1)
            ->where('positionMovements.movements.data', function ($rows) use ($payload) {
                $rows = collect($rows);

                return $rows->isNotEmpty()
                    && $rows->every(fn ($row) => (string) ($row['product']['id'] ?? $row['product_id'] ?? '') === (string) $payload['product_id']
                        && (string) ($row['warehouse']['id'] ?? $row['warehouse_id'] ?? '') === (string) $payload['warehouse_id']);
            }));
});

test('listagem de transferências usa ledger real e overlay Transferir', function () {
    actingAsTenantUser();

    $this->get(route('stock.transfers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Transfers/Index')
            ->has('transfers.data')
            ->has('products')
            ->has('warehouses'));
});

test('transferência com saldo insuficiente retorna erro amigável', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'UX-TRF-ERR-'.substr(uniqid(), -8),
            'name' => 'Produto sem saldo UX',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        $from = Warehouse::query()->where('active', true)->orderBy('name')->first();
        $to = Warehouse::query()->where('active', true)->where('id', '!=', $from?->id)->first();

        if ($from === null || $to === null) {
            return null;
        }

        return [
            'product_id' => $product->id,
            'from_warehouse_id' => $from->id,
            'to_warehouse_id' => $to->id,
        ];
    });

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem dois depósitos ativos.');
    }

    $this->from(route('stock.transfers.index'))
        ->post(route('stock.transfer'), [
            ...$payload,
            'quantity' => 1,
        ])
        ->assertRedirect(route('stock.transfers.index'))
        ->assertSessionHasErrors(['transfer']);
});

test('transferência aparece na listagem após registrar', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'UX-TRF-'.substr(uniqid(), -8),
            'name' => 'Produto transferência UX',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        $from = Warehouse::query()->where('active', true)->orderBy('name')->first();
        $to = Warehouse::query()->where('active', true)->where('id', '!=', $from?->id)->first();

        if ($from === null) {
            return null;
        }

        if ($to === null) {
            $to = Warehouse::query()->create([
                'branch_id' => $from->branch_id,
                'name' => 'Depósito destino UX',
                'code' => 'UX-DST',
                'active' => true,
            ]);
        }

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $from->id],
            ['quantity' => 10, 'reserved_quantity' => 0],
        );

        return [
            'product_id' => $product->id,
            'from_warehouse_id' => $from->id,
            'to_warehouse_id' => $to->id,
        ];
    });

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    $this->from(route('stock.transfers.index'))
        ->post(route('stock.transfer'), [
            ...$payload,
            'quantity' => 1,
            'notes' => 'UX-STK-001',
        ])
        ->assertRedirect();

    $this->get(route('stock.transfers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Transfers/Index')
            ->where('transfers.data', function ($rows) use ($payload) {
                return collect($rows)->contains(function ($row) use ($payload) {
                    return (string) ($row['product_id'] ?? $row['product']['id'] ?? '') === (string) $payload['product_id']
                        && (string) ($row['warehouse_id'] ?? $row['warehouse']['id'] ?? '') === (string) $payload['from_warehouse_id'];
                });
            }));
});

test('usuário autenticado pode transicionar situação do bem seriado', function () {
    actingAsTenantUser();

    $asset = withTenant(fn () => Asset::query()->where('status', 'available')->first());
    $product = withTenant(fn () => Product::query()->find($asset->product_id));

    $response = $this->post(route('products.assets.transition', [$product, $asset]), [
        'status' => 'reserved',
    ]);

    $response->assertRedirect();
    withTenant(fn () => expect($asset->fresh()->status)->toBe('reserved'));
});

test('usuário autenticado pode acessar detalhe do bem seriado', function () {
    actingAsTenantUser();

    $asset = withTenant(fn () => Asset::query()->first());
    $product = withTenant(fn () => Product::query()->find($asset->product_id));

    $response = $this->get(route('products.assets.show', [$product, $asset]));

    // QA2-X-019: a URL direta abre Equipamentos com o bem no overlay.
    $response->assertRedirect(route('products.equipments.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'show',
            'recordId' => $asset->id,
            'data' => [],
        ]);
});

test('movimentações e transferências enviam painel dos últimos 14 dias', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->limit(2)->get();
        expect($warehouses->first())->not->toBeNull();

        $origin = $warehouses->first();
        $destination = $warehouses->count() > 1 ? $warehouses->last() : $origin;
        $product = Product::query()->create([
            'sku' => 'QA-LED-'.substr(uniqid(), -8),
            'name' => 'Produto painel ledger',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $origin->id],
            ['quantity' => 10, 'reserved_quantity' => 0],
        );

        app(StockService::class)->adjust($product, $origin, 4, 'QA painel ledger', null, 'in');

        if ((string) $destination->id !== (string) $origin->id) {
            app(StockService::class)->transfer($product, $origin, $destination, 1, 'QA painel transferência');
        }

        return ['transferred' => (string) $destination->id !== (string) $origin->id];
    });

    $this->get(route('stock.movements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Movements/Index')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
            ->where('dashboard.kpis', function ($kpis) {
                $byKey = collect($kpis)->keyBy('key');

                return (float) $byKey['inbound']['value'] >= 4
                    && (int) $byKey['movements']['value'] >= 1;
            }));

    $transfers = $this->get(route('stock.transfers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Transfers/Index')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights'));

    if ($payload['transferred']) {
        $transfers->assertInertia(fn ($page) => $page
            ->where('dashboard.kpis', function ($kpis) {
                $byKey = collect($kpis)->keyBy('key');

                return (int) $byKey['transfers']['value'] >= 1
                    && (float) $byKey['quantity']['value'] >= 1;
            }));
    }
});

test('posição de estoque envia painel com totais e fluxo de 14 dias', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => 'QA-DASH-'.substr(uniqid(), -8),
            'name' => 'Produto painel QA estoque',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 10,
            'reserved_quantity' => 4,
        ]);

        StockMovement::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => StockMovementType::Entry,
            'quantity' => 3.5,
            'balance_after' => 10,
        ]);
    });

    $totals = withTenant(fn () => [
        'quantity' => round((float) StockBalance::query()->sum('quantity'), 4),
        'reserved' => round((float) StockBalance::query()->sum('reserved_quantity'), 4),
    ]);

    $this->get(route('stock.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Stock/Index')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.movements.categories', 14)
            ->has('dashboard.movements.inbound', 14)
            ->has('dashboard.movements.outbound', 14)
            ->has('dashboard.warehouses.categories')
            ->has('dashboard.insights')
            ->where('dashboard.movements.inbound.13', fn ($value) => (float) $value >= 3.5)
            ->where('dashboard.kpis', function ($kpis) use ($totals) {
                $byKey = collect($kpis)->keyBy('key');

                return abs((float) $byKey['quantity']['value'] - $totals['quantity']) < 0.001
                    && abs((float) $byKey['reserved']['value'] - $totals['reserved']) < 0.001
                    && abs((float) $byKey['available']['value'] - ($totals['quantity'] - $totals['reserved'])) < 0.001
                    && count($byKey['movements']['sparkline']) === 14;
            }));
});

test('painel de movimentações concorda o verbo com a quantidade líquida', function () {
    actingAsTenantUser();
    $this->travelTo('2027-06-15 12:00:00');

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        expect($warehouse)->not->toBeNull();

        $product = Product::query()->create([
            'sku' => 'QA-NET-'.substr(uniqid(), -8),
            'name' => 'Produto saldo líquido QA',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockMovement::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => StockMovementType::Exit,
            'quantity' => -1,
            'balance_after' => 0,
        ]);
    });

    $this->get(route('stock.movements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('dashboard.insights.0.title', 'Saldo caiu')
            ->where('dashboard.insights.0.body', 'Saiu 1 a mais do que entrou.'));

    withTenant(function () {
        $movement = StockMovement::query()->where('quantity', -1)->latest('created_at')->first();
        $movement->update(['quantity' => -2, 'balance_after' => 0]);
    });

    $this->get(route('stock.movements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('dashboard.insights.0.body', 'Saíram 2 a mais do que entraram.'));
});

test('saldo corrido dos bens seriados conta só o que está na prateleira do depósito', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        $product = Product::query()->create([
            'sku' => 'QA-SER-'.substr(uniqid(), -8),
            'name' => 'Gerador saldo corrido QA',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
        ]);
        $assets = collect(range(1, 3))->map(fn (int $index) => Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => AssetType::query()->value('id'),
            'serial_number' => "QA-SC-{$index}-".uniqid(),
            'status' => 'available',
            'warehouse_id' => $warehouse->id,
        ]));
        Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => AssetType::query()->value('id'),
            'serial_number' => 'QA-SC-CLIENTE-'.uniqid(),
            'status' => 'with_client',
            'warehouse_id' => $warehouse->id,
        ]);
        $ledger = app(StockLedger::class);

        $firstExit = $ledger->recordAssetExit($assets[0], StockMovementType::Exit);
        $assets[0]->update(['status' => 'with_client']);
        $secondExit = $ledger->recordAssetExit($assets[1], StockMovementType::Exit);
        $assets[1]->update(['status' => 'with_client']);
        $assets[0]->update(['status' => 'available']);
        $entry = $ledger->recordAssetEntry($assets[0]->fresh());

        expect((float) $firstExit->balance_after)->toBe(2.0)
            ->and((float) $secondExit->balance_after)->toBe(1.0)
            ->and((float) $entry->balance_after)->toBe(2.0);
    });
});
