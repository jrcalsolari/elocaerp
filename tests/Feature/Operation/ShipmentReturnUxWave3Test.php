<?php

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Operation\ReturnService;
use App\Services\Operation\ShipmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Collection;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function wave3UxRentalShipment(string $numberPrefix = 'LOC-UX3-'): array
{
    return withTenant(function () use ($numberPrefix) {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $customer = Partner::query()->where('is_client', true)->firstOrFail();

        $product = Product::query()->create([
            'sku' => 'UX3-SHIP-'.uniqid(),
            'name' => 'Andaime kanban UX3',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => $numberPrefix.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 80,
            'total' => 80,
        ]);
        $rental->attachParty($customer->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 40,
            'total' => 80,
            'sort_order' => 0,
        ]);

        $shipment = app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ]);

        return compact('warehouse', 'customer', 'product', 'rental', 'shipment');
    });
}

function wave3FindRow(iterable $rows, string $id): ?array
{
    return collect($rows)->first(fn ($row) => (string) ($row['id'] ?? '') === $id);
}

function wave3KanbanItems(mixed $kanban): Collection
{
    if ($kanban instanceof Collection) {
        $kanban = $kanban->all();
    }

    if (! is_array($kanban)) {
        return collect();
    }

    return collect($kanban['columns'] ?? [])->flatMap(fn ($column) => $column['items'] ?? []);
}

test('listagem e kanban de envios incluem número da locação e cliente', function () {
    ['customer' => $customer, 'rental' => $rental, 'shipment' => $shipment] = wave3UxRentalShipment();

    actingAsTenantUser();

    $this->get(route('operation.shipments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Shipments/Index')
            ->where('items.data', function ($rows) use ($shipment, $rental, $customer) {
                $row = wave3FindRow($rows, (string) $shipment->id);

                return $row !== null
                    && ($row['document']['number'] ?? null) === $rental->number
                    && ($row['document']['customer']['partner']['name'] ?? null) === $customer->name
                    && ($row['warehouse']['name'] ?? null) !== null;
            }));

    $this->get(route('operation.shipments.index', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Shipments/Index')
            ->where('filters.view', 'kanban')
            ->has('kanban.columns')
            ->where('kanban', function ($kanban) use ($shipment, $rental, $customer) {
                $card = wave3FindRow(wave3KanbanItems($kanban), (string) $shipment->id);

                return $card !== null
                    && ($card['document']['number'] ?? null) === $rental->number
                    && ($card['document']['customer']['partner']['name'] ?? null) === $customer->name
                    && ($card['warehouse']['name'] ?? null) !== null
                    && ! str_starts_with((string) ($card['document']['number'] ?? ''), '#');
            }));
});

test('listagem e kanban de retornos incluem número da locação e cliente', function () {
    ['customer' => $customer, 'product' => $product, 'rental' => $rental, 'warehouse' => $warehouse] = wave3UxRentalShipment('LOC-UX3R-');

    $return = withTenant(fn () => app(ReturnService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'returned_at' => now()->toDateString(),
        'status' => 'received',
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'condition' => 'good',
        ]],
    ]));

    actingAsTenantUser();

    $this->get(route('operation.rental-returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/RentalReturns/Index')
            ->where('items.data', function ($rows) use ($return, $rental, $customer) {
                $row = wave3FindRow($rows, (string) $return->id);

                return $row !== null
                    && ($row['document']['number'] ?? null) === $rental->number
                    && ($row['document']['customer']['partner']['name'] ?? null) === $customer->name;
            }));

    $this->get(route('operation.rental-returns.index', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/RentalReturns/Index')
            ->where('filters.view', 'kanban')
            ->where('kanban', function ($kanban) use ($return, $rental, $customer) {
                $card = wave3FindRow(wave3KanbanItems($kanban), (string) $return->id);

                return $card !== null
                    && ($card['document']['number'] ?? null) === $rental->number
                    && ($card['document']['customer']['partner']['name'] ?? null) === $customer->name
                    && ! str_starts_with((string) ($card['document']['number'] ?? ''), '#');
            }));
});

test('show de retorno inclui itens com produto, S/N e condição', function () {
    ['product' => $qtyProduct, 'rental' => $rental, 'warehouse' => $warehouse] = wave3UxRentalShipment('LOC-UX3S-');

    [$serializedProduct, $asset, $return] = withTenant(function () use ($qtyProduct, $rental, $warehouse) {
        $serializedProduct = Product::query()->create([
            'sku' => 'UX3-SN-'.uniqid(),
            'name' => 'Gerador retornado UX3',
            'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $serializedProduct->id,
            'serial_number' => 'SN-UX3-RETORNO',
            'asset_tag' => 'PAT-UX3-RETORNO',
            'status' => AssetStatus::Available->value,
            'warehouse_id' => $warehouse->id,
        ]);

        $rental->items()->create([
            'product_id' => $serializedProduct->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
            'sort_order' => 1,
        ]);

        app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $serializedProduct->id,
                'asset_id' => $asset->id,
                'quantity' => 1,
            ]],
        ]);

        $return = app(ReturnService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'returned_at' => now()->toDateString(),
            'status' => 'received',
            'items' => [
                [
                    'product_id' => $qtyProduct->id,
                    'quantity' => 1,
                    'condition' => 'good',
                ],
                [
                    'product_id' => $serializedProduct->id,
                    'asset_id' => $asset->id,
                    'quantity' => 1,
                    'condition' => 'damaged',
                ],
            ],
        ]);

        return [$serializedProduct, $asset, $return];
    });

    actingAsTenantUser();

    $this->get(route('operation.rental-returns.index', [
        '_modal' => 'show',
        '_record' => $return->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Operation/RentalReturns/Index')
        ->has('modalProps.record.items', 2)
        ->where('modalProps.record.items', function ($items) use ($qtyProduct, $serializedProduct, $asset) {
            $qty = collect($items)->first(
                fn ($item) => (string) ($item['product_id'] ?? '') === (string) $qtyProduct->id,
            );
            $serialized = collect($items)->first(
                fn ($item) => (string) ($item['asset_id'] ?? '') === (string) $asset->id,
            );

            return $qty !== null
                && ($qty['product']['name'] ?? null) === $qtyProduct->name
                && (float) ($qty['quantity'] ?? 0) === 1.0
                && ($qty['condition'] ?? null) === 'good'
                && $serialized !== null
                && ($serialized['product']['name'] ?? null) === $serializedProduct->name
                && ($serialized['asset']['serial_number'] ?? null) === 'SN-UX3-RETORNO'
                && ($serialized['condition'] ?? null) === 'damaged';
        }));
});

test('kanban de envio sem número de documento não usa UUID no payload de título', function () {
    $shipment = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();

        return Shipment::query()->create([
            'warehouse_id' => $warehouse->id,
            'status' => 'pending',
            'scheduled_date' => now()->toDateString(),
        ]);
    });

    actingAsTenantUser();

    $this->get(route('operation.shipments.index', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kanban', function ($kanban) use ($shipment) {
                $card = wave3FindRow(wave3KanbanItems($kanban), (string) $shipment->id);

                return $card !== null
                    && empty($card['number'])
                    && empty($card['document']['number'] ?? null);
            }));
});
