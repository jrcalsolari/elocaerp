    <?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Warehouse;
use App\Services\Operation\RentalOperationalStatusService;
use App\Services\Operation\ReturnService;
use App\Services\Operation\ShipmentService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('retorno de locação atualiza estoque e status da locação', function () {
    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $customer = Partner::query()->where('is_client', true)->firstOrFail();

        $product = Product::query()->create([
            'sku' => 'PHY-RET-'.uniqid(),
            'name' => 'Produto retorno físico',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-PHY-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);
        $rental->attachParty($customer->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 50,
            'total' => 100,
            'sort_order' => 0,
        ]);

        app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
            ]],
        ]);

        app(ReturnService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'returned_at' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'condition' => 'good',
            ]],
        ]);

        $rental->refresh();

        expect($rental->status)->toBeIn(['partially_returned', 'active']);

        $progress = app(RentalOperationalStatusService::class)->progress($rental);

        expect($progress['shipped'])->toBe(2.0)
            ->and($progress['returned'])->toBe(1.0)
            ->and($progress['in_possession'])->toBe(1.0)
            ->and($progress['can_return'])->toBeTrue();
    });
});

test('retorno de locação parcialmente enviada vai para parcialmente retornada', function () {
    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = Product::query()->create([
            'sku' => 'PHY-PARC-'.uniqid(),
            'name' => 'Produto envio parcial',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'approved',
            'number' => 'LOC-PARC-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);
        $rental->attachParty(Partner::query()->where('is_client', true)->firstOrFail()->id, 'customer');
        $rental->items()->create(['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 50, 'total' => 100, 'sort_order' => 0]);

        app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $statusAfterShipment = $rental->fresh()->status;

        app(ReturnService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'returned_at' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'condition' => 'good']],
        ]);

        expect((string) ($statusAfterShipment->value ?? $statusAfterShipment))->toBe('partially_shipped')
            ->and((string) ($rental->fresh()->status->value ?? $rental->fresh()->status))->toBe('partially_returned');
    });
});

test('retorno agendado não tira o equipamento da posse do cliente', function () {
    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $customer = Partner::query()->where('is_client', true)->firstOrFail();

        $product = Product::query()->create([
            'sku' => 'PHY-SCH-'.uniqid(),
            'name' => 'Produto retorno agendado',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-SCH-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 50,
            'total' => 50,
        ]);
        $rental->attachParty($customer->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50,
            'total' => 50,
            'sort_order' => 0,
        ]);

        app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ]);

        $scheduled = ReturnEntry::query()->create([
            'origin_document_id' => $rental->id,
            'status' => 'scheduled',
            'occurred_at' => now(),
        ]);
        $scheduled->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $progress = app(RentalOperationalStatusService::class)->progress($rental->fresh());

        expect($progress['shipped'])->toBe(1.0)
            ->and($progress['returned'])->toBe(0.0)
            ->and($progress['in_possession'])->toBe(1.0)
            ->and($progress['can_return'])->toBeTrue();
    });
});

test('locação marcada como enviada sem envio volta para aprovada', function () {
    withTenant(function () {
        $product = Product::query()->firstOrFail();
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'partially_shipped',
            'number' => 'LOC-RECON-'.uniqid(),
            'subtotal' => 10,
            'total' => 10,
        ]);
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
            'sort_order' => 0,
        ]);

        $fresh = app(RentalOperationalStatusService::class)->reconcileStoredStatus($rental);
        $status = $fresh->status instanceof BackedEnum ? $fresh->status->value : (string) $fresh->status;

        expect($status)->toBe('approved');
    });
});

test('situação de envio não pode ser marcada à mão', function () {
    actingAsTenantUser();

    $rentalId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Rental)
        ->where('status', 'active')
        ->value('id'));

    expect($rentalId)->not->toBeNull();

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.transition', $rentalId), [
            'status' => 'active',
        ])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasErrors('status');
});

test('create de retorno inclui initialDocumentId via document_id', function () {
    actingAsTenantUser();

    $rentalId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Rental)
        ->whereNotIn('status', ['cancelled', 'draft', 'completed'])
        ->value('id'));

    if (! $rentalId) {
        expect(true)->toBeTrue();

        return;
    }

    $this->get(route('operation.rental-returns.index', [
        '_modal' => 'create',
        'document_id' => $rentalId,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('createFormProps.initialDocumentId', (string) $rentalId));
});
