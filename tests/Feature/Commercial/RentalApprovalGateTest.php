<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Commercial\RentalService;
use App\Services\Operation\ShipmentService;
use App\Support\Fiscal\BillingCycleBillability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * @return array{rental: CommercialDocument, product: Product, warehouse: Warehouse, partner: Partner, cycle: BillingCycle}
 */
function rentalApprovalFixtures(): array
{
    $partner = Partner::query()->where('is_client', true)->firstOrFail();
    $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
    $product = Product::query()->create([
        'sku' => 'APR-'.uniqid(),
        'name' => 'Produto aprovação',
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'rental_enabled' => true,
        'sale_enabled' => false,
        'status' => 'active',
    ]);

    $rental = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'draft',
        'number' => 'LOC-APR-'.uniqid(),
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(30)->toDateString(),
        'subtotal' => 500,
        'total' => 500,
        'metadata' => [
            'billing_next_due_date' => now()->addDays(10)->toDateString(),
            'billing_frequency' => '1 month',
            'billing_repeat_mode' => 'count',
            'billing_repeat_count' => 1,
            'operation_type' => 'rental',
        ],
    ]);

    $rental->attachParty($partner->id, 'customer');
    $rental->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => 500,
        'total' => 500,
        'sort_order' => 0,
    ]);

    $cycle = BillingCycle::query()->create([
        'commercial_document_id' => $rental->id,
        'cycle_number' => 1,
        'period_start' => now()->toDateString(),
        'period_end' => now()->addDays(9)->toDateString(),
        'due_date' => now()->addDays(10)->toDateString(),
        'amount' => 500,
        'status' => 'pending',
    ]);

    return compact('rental', 'product', 'warehouse', 'partner', 'cycle');
}

test('ciclo de locação em aberto não é faturável até aprovação', function () {
    withTenant(function () {
        ['rental' => $rental, 'cycle' => $cycle] = rentalApprovalFixtures();

        expect(BillingCycleBillability::isBillable($cycle->fresh()))->toBeFalse()
            ->and(BillingCycleBillability::blockingReason($cycle->fresh()))->toBe('Aprove a locação antes de faturar.');

        app(RentalService::class)->transition($rental->fresh(), 'approved');

        $cycle = $cycle->fresh();
        $rental = $rental->fresh();

        expect($rental->status)->toBe('approved')
            ->and(BillingCycleBillability::isBillable($cycle))->toBeTrue();
    });
});

test('envio rejeita locação em aberto e aceita após aprovação', function () {
    withTenant(function () {
        ['rental' => $rental, 'product' => $product, 'warehouse' => $warehouse] = rentalApprovalFixtures();

        expect(fn () => app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ]))->toThrow(ValidationException::class);

        app(RentalService::class)->transition($rental->fresh(), 'approved');

        $shipment = app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->fresh()->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ]);

        expect($shipment)->not->toBeNull();
    });
});

test('O.S. com contrato em aberto é rejeitada e aceita após aprovação', function () {
    actingAsTenantUser();
    ['rental' => $rental, 'product' => $product, 'partner' => $partner, 'warehouse' => $warehouse] = withTenant(fn () => rentalApprovalFixtures());

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $rental->branch_id,
        'warehouse_id' => $warehouse->id,
        'partner_id' => $partner->id,
        'equipment_source' => 'rental',
        'rental_id' => $rental->id,
        'equipments' => [[
            'name' => 'Item locado',
            'product_id' => $product->id,
        ]],
    ])->assertSessionHasErrors('rental_id');

    withTenant(fn () => app(RentalService::class)->transition(
        CommercialDocument::query()->findOrFail($rental->id),
        'approved',
    ));

    actingAsTenantUser();
    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $rental->branch_id,
        'warehouse_id' => $warehouse->id,
        'partner_id' => $partner->id,
        'equipment_source' => 'rental',
        'rental_id' => $rental->id,
        'equipments' => [[
            'name' => 'Item locado',
            'product_id' => $product->id,
        ]],
    ])->assertRedirect();
});

test('lookup de contratos para O.S. inclui locação aprovada mas chamado não lista aprovada', function () {
    actingAsTenantUser();
    ['rental' => $rental, 'partner' => $partner] = withTenant(fn () => rentalApprovalFixtures());

    $ticketLookup = $this->getJson(route('api.lookup.partners.active-rentals', $partner->id));
    $osLookup = $this->getJson(route('api.lookup.partners.active-rentals', $partner->id).'?purpose=service_order');

    $ticketLookup->assertOk();
    $osLookup->assertOk();

    expect(collect($ticketLookup->json('rentals'))->pluck('id'))->not->toContain($rental->id)
        ->and(collect($osLookup->json('rentals'))->pluck('id'))->not->toContain($rental->id);

    withTenant(fn () => app(RentalService::class)->transition(
        CommercialDocument::query()->findOrFail($rental->id),
        'approved',
    ));

    actingAsTenantUser();

    $ticketAfter = $this->getJson(route('api.lookup.partners.active-rentals', $partner->id));
    $osAfter = $this->getJson(route('api.lookup.partners.active-rentals', $partner->id).'?purpose=service_order');

    expect(collect($ticketAfter->json('rentals'))->pluck('id'))->not->toContain($rental->id)
        ->and(collect($osAfter->json('rentals'))->pluck('id'))->toContain($rental->id);
});

test('reabrir locação aprovada falha quando já existe ciclo faturado', function () {
    withTenant(function () {
        ['rental' => $rental, 'cycle' => $cycle] = rentalApprovalFixtures();

        app(RentalService::class)->transition($rental->fresh(), 'approved');
        $cycle->update(['status' => 'invoiced']);

        expect(fn () => app(RentalService::class)->transition($rental->fresh(), 'draft'))
            ->toThrow(ValidationException::class);
    });
});

test('transição direta de rascunho para aprovada via serviço', function () {
    withTenant(function () {
        ['rental' => $rental] = rentalApprovalFixtures();

        $updated = app(RentalService::class)->transition($rental, 'approved');

        expect($updated->status)->toBe('approved');
    });
});
