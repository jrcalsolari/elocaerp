<?php

use App\Enums\ControlMode;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function stockAdjustUxPayload(?float $initialQuantity = 10): ?array
{
    return withTenant(function () use ($initialQuantity) {
        $warehouse = Warehouse::query()->where('active', true)->orderBy('name')->first();

        if ($warehouse === null) {
            return null;
        }

        $product = Product::query()->create([
            'sku' => 'UX-ADJ-'.substr(uniqid(), -8),
            'name' => 'Produto ajuste UX',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 10,
            'unit' => 'UN',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $initialQuantity, 'reserved_quantity' => 0],
        );

        return [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
        ];
    });
}

test('ajuste de entrada com quantidade positiva aumenta o saldo', function () {
    actingAsTenantUser();

    $payload = stockAdjustUxPayload(4);

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    $this->from(route('stock.index'))
        ->post(route('stock.adjust'), [
            ...$payload,
            'direction' => 'in',
            'quantity' => 3,
            'notes' => 'Entrada UX-STK-003',
        ])
        ->assertRedirect(route('stock.index'))
        ->assertSessionHas('success');

    withTenant(function () use ($payload) {
        $balance = StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->first();

        expect((float) $balance?->quantity)->toBe(7.0)
            ->and(StockMovement::query()
                ->where('product_id', $payload['product_id'])
                ->where('notes', 'Entrada UX-STK-003')
                ->value('quantity'))->toEqual(3);
    });
});

test('ajuste de saida com quantidade positiva reduz o saldo', function () {
    actingAsTenantUser();

    $payload = stockAdjustUxPayload(8);

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    $this->from(route('stock.index'))
        ->post(route('stock.adjust'), [
            ...$payload,
            'direction' => 'out',
            'quantity' => 2,
            'notes' => 'Saída UX-STK-003',
        ])
        ->assertRedirect(route('stock.index'));

    withTenant(function () use ($payload) {
        $balance = StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->first();

        expect((float) $balance?->quantity)->toBe(6.0)
            ->and(StockMovement::query()
                ->where('product_id', $payload['product_id'])
                ->where('notes', 'Saída UX-STK-003')
                ->value('quantity'))->toEqual(-2);
    });
});

test('ajuste com direcao rejeita quantidade negativa', function () {
    actingAsTenantUser();

    $payload = stockAdjustUxPayload(5);

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    $this->from(route('stock.index'))
        ->post(route('stock.adjust'), [
            ...$payload,
            'direction' => 'out',
            'quantity' => -2,
            'notes' => 'Sinal inválido',
        ])
        ->assertSessionHasErrors('quantity');

    withTenant(function () use ($payload) {
        $balance = StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->first();

        expect((float) $balance?->quantity)->toBe(5.0);
    });
});

test('ajuste sem direcao ainda aceita quantidade negativa na api', function () {
    actingAsTenantUser();

    $payload = stockAdjustUxPayload(9);

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    $this->from(route('stock.index'))
        ->post(route('stock.adjust'), [
            ...$payload,
            'quantity' => -3,
            'notes' => 'Compat API signed qty',
        ])
        ->assertRedirect(route('stock.index'));

    withTenant(function () use ($payload) {
        $balance = StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->first();

        expect((float) $balance?->quantity)->toBe(6.0);
    });
});

test('ajuste de saída não consome a quantidade reservada', function () {
    actingAsTenantUser();

    $payload = stockAdjustUxPayload(4);

    if ($payload === null) {
        $this->markTestSkipped('Tenant sem depósito ativo.');
    }

    withTenant(function () use ($payload) {
        StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->update(['reserved_quantity' => 1]);
    });

    $this->from(route('stock.index'))
        ->post(route('stock.adjust'), [
            ...$payload,
            'direction' => 'out',
            'quantity' => 4,
        ])
        ->assertSessionHasErrors('quantity');

    withTenant(function () use ($payload) {
        $balance = StockBalance::query()
            ->where('product_id', $payload['product_id'])
            ->where('warehouse_id', $payload['warehouse_id'])
            ->first();

        expect((float) $balance?->quantity)->toBe(4.0)
            ->and((float) $balance?->reserved_quantity)->toBe(1.0);
    });

    $destinationId = withTenant(function () use ($payload) {
        $origin = Warehouse::query()->find($payload['warehouse_id']);
        $destination = Warehouse::query()
            ->where('active', true)
            ->where('id', '!=', $payload['warehouse_id'])
            ->first();

        if ($destination === null) {
            $destination = Warehouse::query()->create([
                'branch_id' => $origin?->branch_id,
                'name' => 'Depósito destino reserva',
                'code' => 'QA-RSV',
                'active' => true,
            ]);
        }

        return $destination->id;
    });

    $this->from(route('stock.transfers.index'))
        ->post(route('stock.transfer'), [
            'product_id' => $payload['product_id'],
            'from_warehouse_id' => $payload['warehouse_id'],
            'to_warehouse_id' => $destinationId,
            'quantity' => 4,
        ])
        ->assertSessionHasErrors('transfer');
});
