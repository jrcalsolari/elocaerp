<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityService;
use App\Services\Commercial\RentalDispatchOverdueDetector;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa2rQuantityProduct(string $sku): Product
{
    return Product::query()->create([
        'name' => 'Escora QA2R '.$sku,
        'sku' => $sku,
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
        'sale_price' => 10,
    ]);
}

/**
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $commitment
 */
function qa2rRental(Product $product, array $document, array $commitment): CommercialDocument
{
    $rental = CommercialDocument::query()->create(array_merge(['type' => 'rental', 'status' => 'active', 'total' => 100], $document));

    OperationalCommitment::query()->create(array_merge([
        'commercial_document_id' => $rental->id,
        'product_id' => $product->id,
        'commitment_type' => CommitmentType::Rental,
        'availability_type' => AvailabilityType::Rented,
        'status' => 'active',
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(10)->toDateString(),
    ], $commitment));

    return $rental;
}

/**
 * @param  array<int, array<string, mixed>>  $lines
 */
function qa2rReceivedReturn(CommercialDocument $rental, array $lines): ReturnEntry
{
    $return = ReturnEntry::query()->create([
        'origin_document_id' => $rental->id,
        'status' => 'received',
        'number' => 'DEV-'.Str::random(6),
    ]);

    foreach ($lines as $line) {
        CommercialDocumentItem::query()->create(array_merge(['commercial_document_id' => $return->id, 'condition' => 'good'], $line));
    }

    return $return;
}

test('QA2-COM-015: locação devolvida e concluída libera o compromisso e o que voltou não conta duas vezes', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa2rQuantityProduct('QA2R-DEV-TOTAL');
        $ledger = app(StockLedger::class);
        $ledger->getOrCreateBalance($product, $warehouse)->update(['quantity' => 30]);

        $rental = qa2rRental($product, ['warehouse_id' => $warehouse->id], ['quantity' => 10]);
        $ledger->recordShipmentExit($product, $warehouse, 10, $rental);
        $ledger->recordShipmentEntry($product, $warehouse, 10, $rental);
        qa2rReceivedReturn($rental, [['product_id' => $product->id, 'quantity' => 10]]);
        $rental->update(['status' => 'completed']);

        $check = app(AvailabilityService::class)->check($product->id, now()->addDay()->toDateString(), now()->addDays(5)->toDateString());

        expect($check['stock'])->toEqual(30)
            ->and($check['available_qty'])->toEqual(30);
    });
});

test('QA2-COM-015: retorno parcial libera só o que voltou; bem retornado deixa de ocupar', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa2rQuantityProduct('QA2R-DEV-PARCIAL');
        $ledger = app(StockLedger::class);
        $ledger->getOrCreateBalance($product, $warehouse)->update(['quantity' => 30]);

        $rental = qa2rRental($product, ['warehouse_id' => $warehouse->id, 'status' => 'partially_returned'], ['quantity' => 10]);
        $ledger->recordShipmentExit($product, $warehouse, 10, $rental);
        $ledger->recordShipmentEntry($product, $warehouse, 4, $rental);
        qa2rReceivedReturn($rental, [['product_id' => $product->id, 'quantity' => 4]]);

        $check = app(AvailabilityService::class)->check($product->id, now()->addDay()->toDateString(), now()->addDays(5)->toDateString());

        // 30 físicas (26 na prateleira + 4 voltaram → 24 + 6 com cliente): ainda comprometidas só as 6 que não voltaram.
        expect($check['stock'])->toEqual(30)
            ->and($check['available_qty'])->toEqual(24);

        $serialized = Product::query()->create([
            'name' => 'Betoneira QA2R', 'sku' => 'QA2R-BET', 'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true, 'rental_enabled' => true, 'status' => 'active',
        ]);
        $assets = collect(range(1, 2))->map(fn (int $index) => Asset::query()->create([
            'product_id' => $serialized->id, 'serial_number' => 'QA2R-BET-'.$index, 'asset_tag' => 'QA2R-BET-'.$index,
            'status' => 'available', 'warehouse_id' => $warehouse->id,
        ]));
        $assetRental = qa2rRental($serialized, ['warehouse_id' => $warehouse->id, 'status' => 'partially_returned'], ['quantity' => 1, 'asset_id' => $assets[0]->id]);
        OperationalCommitment::query()->create([
            'commercial_document_id' => $assetRental->id, 'product_id' => $serialized->id, 'asset_id' => $assets[1]->id,
            'commitment_type' => CommitmentType::Rental, 'availability_type' => AvailabilityType::Rented, 'status' => 'active',
            'quantity' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(10)->toDateString(),
        ]);
        qa2rReceivedReturn($assetRental, [['product_id' => $serialized->id, 'asset_id' => $assets[0]->id, 'quantity' => 1]]);

        $assetCheck = app(AvailabilityService::class)->check($serialized->id, now()->addDay()->toDateString(), now()->addDays(5)->toDateString());

        expect($assetCheck['available_qty'])->toEqual(1);
    });
});

test('QA2-COM-018: compromisso sem depósito cai no depósito padrão da filial do documento e não conta nos outros', function () {
    actingAsTenantUser();

    withTenant(function () {
        $main = Warehouse::query()->where('active', true)->whereNotNull('branch_id')->firstOrFail();
        $branchDefault = Warehouse::defaultIdForBranch((string) $main->branch_id);
        $other = Warehouse::query()->create(['branch_id' => Branch::query()->create(['name' => 'Filial QA2R Outra', 'active' => true])->id, 'name' => 'ZZ Depósito QA2R outra filial', 'code' => 'QA2R-OUT', 'active' => true]);
        $product = qa2rQuantityProduct('QA2R-SEM-DEP');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $branchDefault, 'quantity' => 5, 'reserved_quantity' => 0]);

        qa2rRental($product, ['branch_id' => $main->branch_id], ['quantity' => 1]);
        $orphan = qa2rRental($product, [], ['quantity' => 2]);
        // Sem filial nem depósito em lugar nenhum (o model preenche a filial padrão ao criar).
        CommercialDocument::query()->whereKey($orphan->id)->orWhere('origin_document_id', $orphan->id)->update(['branch_id' => null]);

        $today = now()->toDateString();
        $service = app(AvailabilityService::class);

        expect($service->check($product->id, $today, $today, $other->id)['available_qty'])->toEqual(0)
            ->and($service->check($product->id, $today, $today, $other->id)['committed'] ?? 0)->toEqual(0)
            ->and($service->check($product->id, $today, $today, $branchDefault)['available_qty'])->toEqual(4)
            ->and($service->check($product->id, $today, $today)['available_qty'])->toEqual(2);
    });
});

test('QA2-COM-017: locação acima do saldo livre é recusada por item; editar sem aumentar continua possível', function () {
    actingAsTenantUser();

    [$product, $client, $warehouse] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa2rQuantityProduct('QA2R-OVERBOOK');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 4, 'reserved_quantity' => 0]);

        return [$product, Partner::query()->where('is_client', true)->firstOrFail(), $warehouse];
    });

    $payload = fn (float $quantity, array $extra = []) => array_merge([
        'partner_id' => $client->id,
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->addDays(2)->toDateString(),
        'end_date' => now()->addDays(12)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 10]],
    ], $extra);

    $this->post(route('commercial.rentals.store'), $payload(5))
        ->assertSessionHasErrors(['items.0.quantity' => 'Saldo livre no período: 4; pedido: 5. Reduza a quantidade ou escolha outro período ou depósito.']);

    $this->post(route('commercial.rentals.store'), $payload(3))->assertSessionHasNoErrors();

    $rental = withTenant(fn () => CommercialDocument::query()->where('type', 'rental')->whereHas('items', fn ($query) => $query->where('product_id', $product->id))->firstOrFail());

    // Estoque encolheu depois da locação (agora há excesso): editar sem aumentar a quantidade continua permitido.
    withTenant(fn () => StockBalance::query()->where('product_id', $product->id)->update(['quantity' => 2]));

    $this->put(route('commercial.rentals.update', $rental->id), $payload(3, ['notes' => 'QA2R editada']))
        ->assertSessionHasNoErrors();

    $this->put(route('commercial.rentals.update', $rental->id), $payload(4))
        ->assertSessionHasErrors('items.0.quantity');
});

test('QA2-COM-019: locação vencida e nunca enviada ganha o indicador derivado na listagem', function () {
    actingAsTenantUser();

    [$expired, $shippedLate] = withTenant(function () {
        $product = qa2rQuantityProduct('QA2R-VENCIDA');
        $period = ['start_date' => now()->subDays(30)->toDateString(), 'end_date' => now()->subDays(10)->toDateString(), 'quantity' => 1];

        return [
            qa2rRental($product, ['status' => 'signed', 'number' => 'QA2R-SIGNED'] + array_intersect_key($period, ['start_date' => 1, 'end_date' => 1]), $period),
            qa2rRental($product, ['status' => 'active', 'number' => 'QA2R-ACTIVE'] + array_intersect_key($period, ['start_date' => 1, 'end_date' => 1]), $period),
        ];
    });

    $detector = app(RentalDispatchOverdueDetector::class);

    expect(withTenant(fn () => $detector->isExpiredWithoutShipment($expired->fresh())))->toBeTrue()
        ->and(withTenant(fn () => $detector->isExpiredWithoutShipment($shippedLate->fresh())))->toBeFalse();

    $this->get(route('commercial.rentals.index', ['search' => 'QA2R-']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('items.data', function ($rows) {
            $flags = collect($rows)->pluck('expired_without_shipment', 'number');

            return $flags->get('QA2R-SIGNED') === true && $flags->get('QA2R-ACTIVE') === false;
        }));
});

test('QA2-COM-021: data inválida na URL da disponibilidade mantém busca e depósito', function () {
    actingAsTenantUser();

    $warehouse = withTenant(fn () => Warehouse::query()->where('active', true)->firstOrFail());

    $this->get(route('availability.index', [
        'start_date' => '13/12/2026',
        'end_date' => '2026-12-20',
        'search' => 'ESC-4M',
        'warehouse_id' => $warehouse->id,
    ]))
        ->assertRedirect(route('availability.index', ['end_date' => '2026-12-20', 'search' => 'ESC-4M', 'warehouse_id' => $warehouse->id]))
        ->assertSessionHasErrors('start_date');
});

test('QA2-COM-014: orçamento sem depósito grava o depósito padrão da filial escolhida', function () {
    actingAsTenantUser();

    [$product, $client, $branchId, $expectedWarehouse] = withTenant(function () {
        $main = Warehouse::query()->where('active', true)->whereNotNull('branch_id')->firstOrFail();
        Warehouse::query()->create(['branch_id' => Branch::query()->create(['name' => 'Filial QA2R Outra', 'active' => true])->id, 'name' => 'AA Depósito QA2R primeiro', 'code' => 'QA2R-AA', 'active' => true]);

        return [
            qa2rQuantityProduct('QA2R-ORC'),
            Partner::query()->where('is_client', true)->firstOrFail(),
            $main->branch_id,
            Warehouse::defaultIdForBranch((string) $main->branch_id),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'branch_id' => $branchId,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ])->assertSessionHasNoErrors();

    $quotation = withTenant(fn () => CommercialDocument::query()->where('type', 'quotation')->whereHas('items', fn ($query) => $query->where('product_id', $product->id))->firstOrFail());

    expect($quotation->warehouse_id)->toBe($expectedWarehouse);
});
