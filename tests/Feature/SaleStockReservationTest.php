<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Operation\PurchaseService;
use App\Services\Operation\PurchaseStatusService;
use App\Services\Stock\SaleStockReservationService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function quantityTrackedSaleFixture(float $stockQty = 10): array
{
    return withTenant(function () use ($stockQty) {
        $warehouse = Warehouse::query()->where('active', true)->first();

        $product = Product::query()->create([
            'sku' => 'QTY-RES-'.uniqid(),
            'name' => 'Produto quantitativo reserva',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 50,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $stockQty, 'reserved_quantity' => 0],
        );

        return compact('product', 'warehouse');
    });
}

test('venda quantitativa reserva parcial e grava faltante sem saída de estoque', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(10);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 15,
            'unit_price' => 50,
            'total' => 750,
        ]],
    ])->assertRedirect();

    withTenant(function () use ($product, $warehouse) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $balance->quantity)->toBe(10.0)
            ->and((float) $balance->reserved_quantity)->toBe(10.0);

        $item = CommercialDocumentItem::query()
            ->where('product_id', $product->id)
            ->latest()
            ->first();

        expect((float) $item->reserved_quantity)->toBe(10.0)
            ->and((float) $item->shortage_quantity)->toBe(5.0);

        expect(
            StockMovement::query()
                ->where('product_id', $product->id)
                ->where('track', StockMovementTrack::Sale)
                ->where('type', StockMovementType::Exit)
                ->count(),
        )->toBe(0);
    });
});

test('emitir NF-e com faltante bloqueia e não baixa estoque', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(5);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 8,
            'unit_price' => 10,
            'total' => 80,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.emit-nfe', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('error');

    withTenant(function () use ($product) {
        expect(
            StockMovement::query()
                ->where('product_id', $product->id)
                ->where('type', StockMovementType::Exit)
                ->count(),
        )->toBe(0);
    });
});

test('NF-e com estoque completo baixa e zera reserva', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(10);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'status' => CommercialDocumentStatus::Draft->value,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 4,
            'unit_price' => 10,
            'total' => 40,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->latest()->first());

    withTenant(function () use ($sale) {
        app(SaleStockReservationService::class)->assertCanInvoice($sale->fresh('items'));
        app(SaleStockReservationService::class)->fulfill($sale->fresh('items'));
    });

    withTenant(function () use ($product, $warehouse, $sale) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $balance->quantity)->toBe(6.0)
            ->and((float) $balance->reserved_quantity)->toBe(0.0);

        $item = $sale->items()->first();
        expect((float) $item->fresh()->reserved_quantity)->toBe(0.0);

        expect(
            StockMovement::query()
                ->where('reference_id', $sale->id)
                ->where('type', StockMovementType::Exit)
                ->count(),
        )->toBe(1);
    });
});

test('cancelamento devolve reserva ao saldo', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(10);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 10,
            'total' => 30,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->latest()->first());

    withTenant(function () use ($sale) {
        app(EntityCancellationService::class)->cancel($sale->fresh('items'), reason: 'Teste de cancelamento');
    });

    withTenant(function () use ($product, $warehouse) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $balance->reserved_quantity)->toBe(0.0);
    });
});

test('entrada de compra cobre falta do pedido mais antigo', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(0);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());
    $supplier = withTenant(fn () => Partner::query()->where('is_supplier', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_price' => 10,
            'total' => 50,
        ]],
    ]);

    $purchase = withTenant(function () use ($warehouse, $supplier, $product) {
        $doc = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::PurchaseOrder,
            'status' => CommercialDocumentStatus::Draft->value,
            'number' => 'PO-TEST-'.uniqid(),
            'branch_id' => $warehouse->branch_id,
            'warehouse_id' => $warehouse->id,
            'subtotal' => 100,
            'total' => 100,
        ]);

        $doc->attachParty($supplier->id, 'supplier');
        $doc->items()->create([
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_price' => 20,
            'total' => 100,
        ]);

        return $doc;
    });

    withTenant(function () use ($purchase) {
        app(PurchaseStatusService::class)->transition($purchase->fresh('items'), CommercialDocumentStatus::Approved->value);
    });

    withTenant(function () use ($product) {
        $item = CommercialDocumentItem::query()
            ->where('product_id', $product->id)
            ->whereHas('document', fn ($q) => $q->where('type', CommercialDocumentType::Sale))
            ->first();

        expect((float) $item->shortage_quantity)->toBe(0.0)
            ->and((float) $item->reserved_quantity)->toBe(5.0);
    });
});

test('compra criada já confirmada cobre falta do pedido', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(0);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());
    $supplier = withTenant(fn () => Partner::query()->where('is_supplier', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 4,
            'unit_price' => 10,
            'total' => 40,
        ]],
    ]);

    withTenant(function () use ($warehouse, $supplier, $product) {
        app(PurchaseService::class)->create([
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
            'partner_id' => $supplier->id,
            'status' => CommercialDocumentStatus::Approved->value,
            'discount' => null,
            'freight_amount' => null,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 4,
                'unit_price' => 10,
                'total' => 40,
            ]],
        ]);
    });

    withTenant(function () use ($product, $warehouse) {
        $item = CommercialDocumentItem::query()
            ->where('product_id', $product->id)
            ->whereHas('document', fn ($q) => $q->where('type', CommercialDocumentType::Sale))
            ->first();

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $item->shortage_quantity)->toBe(0.0)
            ->and((float) $item->reserved_quantity)->toBe(4.0)
            ->and((float) $balance->quantity)->toBe(4.0)
            ->and((float) $balance->reserved_quantity)->toBe(4.0);
    });
});

test('editar venda em rascunho reserva de novo a quantidade', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(10);
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 4,
            'unit_price' => 10,
            'total' => 40,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->put(route('operation.sales.update', $sale->id), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 6,
            'unit_price' => 10,
            'total' => 60,
        ]],
    ])->assertRedirect();

    withTenant(function () use ($product, $warehouse, $sale) {
        $item = CommercialDocumentItem::query()->where('commercial_document_id', $sale->id)->first();
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $item->quantity)->toBe(6.0)
            ->and((float) $item->reserved_quantity)->toBe(6.0)
            ->and((float) $item->shortage_quantity)->toBe(0.0)
            ->and((float) $balance->reserved_quantity)->toBe(6.0)
            ->and((float) $balance->quantity)->toBe(10.0);
    });
});

test('formulário de venda informa o estoque disponível do produto', function () {
    ['product' => $product, 'warehouse' => $warehouse] = quantityTrackedSaleFixture(12);

    actingAsTenantUser();

    $response = $this->get(route('operation.sales.index', [
        'product_ids' => [$product->id],
        'warehouse_id' => $warehouse->id,
    ]));

    $response->assertOk();

    $positions = $response->original->getData()['page']['props']['createFormProps']['stockPositions'];

    expect((float) ($positions[$product->id]['available'] ?? -1))->toBe(12.0);
});
