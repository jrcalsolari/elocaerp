<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityInventory;
use App\Services\Commercial\AvailabilityMatrixService;
use App\Services\Commercial\AvailabilityService;
use App\Services\CustomField\CustomFieldService;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qaQuantityProduct(string $sku): Product
{
    return Product::query()->create([
        'name' => 'Escora QA2 '.$sku,
        'sku' => $sku,
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
    ]);
}

/**
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $commitment
 */
function qaRentalCommitment(Product $product, array $document, array $commitment): CommercialDocument
{
    $rental = CommercialDocument::query()->create(array_merge(['type' => 'rental', 'status' => 'active', 'total' => 100], $document));

    OperationalCommitment::query()->create(array_merge([
        'commercial_document_id' => $rental->id,
        'product_id' => $product->id,
        'commitment_type' => CommitmentType::Rental,
        'availability_type' => AvailabilityType::Rented,
        'status' => 'active',
    ], $commitment));

    return $rental;
}

/**
 * @return array<string, array<string, mixed>>
 */
function qaMatrixDays(Product $product, string $start, string $end, ?string $warehouseId = null): array
{
    $matrix = app(AvailabilityMatrixService::class)->matrix(
        Request::create('/', 'GET', ['search' => $product->sku]),
        $start,
        $end,
        app(CustomFieldService::class),
        $warehouseId,
    );
    $row = collect($matrix['rows'])->firstWhere('id', $product->id);

    return collect($row['days'])->keyBy('date')->all();
}

test('QA2-COM-006: quantitativo enviado não é subtraído duas vezes e volta no fim da vigência', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qaQuantityProduct('QA2-ESC-4M');
        $ledger = app(StockLedger::class);
        $ledger->getOrCreateBalance($product, $warehouse)->update(['quantity' => 81]);

        $rental = qaRentalCommitment($product, ['warehouse_id' => $warehouse->id], [
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'quantity' => 30,
        ]);
        $ledger->recordShipmentExit($product, $warehouse, 30, $rental);

        $days = qaMatrixDays($product, now()->toDateString(), now()->addDays(10)->toDateString());
        $during = $days[now()->toDateString()];
        $after = $days[now()->addDays(8)->toDateString()];

        expect((float) StockBalance::query()->where('product_id', $product->id)->sum('quantity'))->toBe(51.0)
            ->and($during['stock'])->toBe(81)
            ->and($during['confirmed'])->toBe(30)
            ->and($during['available'])->toBe(51)
            ->and($after['confirmed'])->toBe(0)
            ->and($after['available'])->toBe(81);
    });
});

test('QA2-COM-006: reserva de venda sai do pool de locação do quantitativo', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qaQuantityProduct('QA2-POOL');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 20, 'reserved_quantity' => 4]);

        $snapshot = app(AvailabilityInventory::class)->stockSnapshot($product);

        expect($snapshot['stock'])->toBe(16.0)
            ->and($snapshot['sale_reserved'])->toBe(4.0);
    });
});

test('QA2-COM-007: locação nunca enviada com vigência vencida não ocupa dias futuros; enviada e atrasada fica em risco', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = Product::query()->create([
            'name' => 'Betoneira QA2', 'sku' => 'QA2-BET', 'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true, 'rental_enabled' => true, 'status' => 'active',
        ]);

        foreach (range(1, 3) as $index) {
            Asset::query()->create([
                'product_id' => $product->id, 'serial_number' => 'QA2-BET-'.$index,
                'asset_tag' => 'QA2-BET-'.$index, 'status' => 'available', 'warehouse_id' => $warehouse->id,
            ]);
        }

        $expiredPeriod = ['start_date' => now()->subDays(20)->toDateString(), 'end_date' => now()->subDays(5)->toDateString(), 'quantity' => 1];

        foreach (['signed', 'approved', 'reserved'] as $status) {
            qaRentalCommitment($product, ['status' => $status], $expiredPeriod);
        }

        $future = now()->addDays(3)->toDateString();
        $cell = qaMatrixDays($product, $future, $future)[$future];

        expect($cell['confirmed'])->toBe(0)
            ->and($cell['at_risk'])->toBe(0)
            ->and($cell['available'])->toBe(3)
            ->and($cell['available_worst'])->toBe(3);

        qaRentalCommitment($product, ['status' => 'active'], $expiredPeriod);

        $cell = qaMatrixDays($product, $future, $future)[$future];

        expect($cell['at_risk'])->toBe(1)
            ->and($cell['tone'])->toBe('at_risk')
            ->and($cell['available_worst'])->toBe(2);
    });
});

test('QA2-COM-009: filtro de depósito também restringe os compromissos', function () {
    actingAsTenantUser();

    withTenant(function () {
        $main = Warehouse::query()->where('active', true)->firstOrFail();
        $branch = Warehouse::query()->create([
            'branch_id' => $main->branch_id, 'name' => 'Depósito QA2 Campinas', 'code' => 'QA2-CPS', 'active' => true,
        ]);
        $product = qaQuantityProduct('QA2-DEP');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $main->id, 'quantity' => 10, 'reserved_quantity' => 0]);
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $branch->id, 'quantity' => 4, 'reserved_quantity' => 0]);

        qaRentalCommitment($product, ['warehouse_id' => $main->id, 'status' => 'approved'], [
            'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(), 'quantity' => 6,
        ]);

        $today = now()->toDateString();
        $branchCell = qaMatrixDays($product, $today, $today, $branch->id)[$today];
        $mainCell = qaMatrixDays($product, $today, $today, $main->id)[$today];

        expect($branchCell['stock'])->toBe(4)
            ->and($branchCell['confirmed'])->toBe(0)
            ->and($branchCell['available'])->toBe(4)
            ->and($mainCell['confirmed'])->toBe(6)
            ->and($mainCell['available'])->toBe(4);

        $check = app(AvailabilityService::class)->check($product->id, $today, $today, $branch->id);
        expect($check['available_qty'])->toBe(4);
    });
});

test('QA2-COM-010: célula separa confirmado, projetado e em risco e o Disponível considera só o confirmado', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qaQuantityProduct('QA2-CAMADAS');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10, 'reserved_quantity' => 0]);
        $today = now()->toDateString();

        qaRentalCommitment($product, [], ['start_date' => $today, 'end_date' => $today, 'quantity' => 2]);
        qaRentalCommitment($product, ['status' => 'approved'], [
            'commitment_type' => CommitmentType::Reservation, 'availability_type' => AvailabilityType::Reserved,
            'start_date' => $today, 'end_date' => $today, 'quantity' => 3,
        ]);
        qaRentalCommitment($product, [], ['start_date' => now()->subDays(9)->toDateString(), 'end_date' => now()->subDay()->toDateString(), 'quantity' => 1]);

        $cell = qaMatrixDays($product, $today, $today)[$today];

        expect($cell['confirmed'])->toBe(2)
            ->and($cell['projected'])->toBe(3)
            ->and($cell['at_risk'])->toBe(1)
            ->and($cell['available'])->toBe(8)
            ->and($cell['available_projected'])->toBe(5)
            ->and($cell['available_worst'])->toBe(4);
    });
});

test('QA2-COM-008: datas inválidas na consulta viram erro de validação, nunca 500', function () {
    actingAsTenantUser();

    $this->get(route('availability.index', ['start_date' => '13/12/2026', 'end_date' => '20/12/2026']))
        ->assertRedirect(route('availability.index'))
        ->assertSessionHasErrors(['start_date', 'end_date']);

    $this->get(route('availability.index', ['start_date' => 'abc']))
        ->assertSessionHasErrors('start_date');

    $this->get(route('availability.index', ['start_date' => '2027-02-27', 'end_date' => '2027-02-29']))
        ->assertSessionHasErrors('end_date');

    $this->get(route('availability.index', ['start_date' => '2026-12-28', 'end_date' => '2026-12-20']))
        ->assertSessionHasErrors(['end_date' => 'O fim do período consultado deve ser igual ou posterior ao início.']);

    $this->get(route('availability.index', ['rent_start' => '2026-12-28', 'rent_end' => '2026-12-20']))
        ->assertSessionHasErrors(['rent_end' => 'O fim do período da locação deve ser igual ou posterior ao início.']);

    $this->postJson(route('availability.check'), ['start_date' => '13/12/2026', 'end_date' => '2026-12-20'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('start_date');

    $this->getJson(route('availability.calendar', ['month' => '2026-13']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('month');
});

test('QA2-COM-008: período maior que o limite é cortado com aviso', function () {
    actingAsTenantUser();

    $this->get(route('availability.index', ['start_date' => '2026-12-01', 'end_date' => '2027-03-01']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('matrix.truncated', true)
            ->where('matrix.end_date', '2026-12-31')
            ->where('matrix.requested_end_date', '2027-03-01')
            ->where('matrix.max_days', 31));

    $this->get(route('availability.index', ['start_date' => '2026-12-01', 'end_date' => '2026-12-07']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('matrix.truncated', false));
});
