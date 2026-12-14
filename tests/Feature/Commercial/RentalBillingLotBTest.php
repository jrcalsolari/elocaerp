<?php

use App\Enums\ControlMode;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Fiscal\BillingCycleGeneratorService;
use App\Services\Fiscal\BillingRecurringService;
use App\Services\Operation\ReturnService;
use App\Services\Operation\ShipmentService;
use App\Services\Organization\TenantSettingService;
use App\Support\Fiscal\BillingCycleBillability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

/**
 * Lote B (decisões do usuário de 2026-12-14): QA2-COM-067, 068, 069, 072 e 074.
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->travelTo('2026-12-14 10:00:00');
    actingAsTenantUser();
});

function lotBWarehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->orderBy('name')->firstOrFail();
}

function lotBProduct(Warehouse $warehouse): Product
{
    $product = Product::query()->create([
        'name' => 'Andaime lote B',
        'sku' => 'LOTB-'.Str::upper(Str::random(5)),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'rental_enabled' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'unit' => 'UN',
    ]);

    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => 5, 'reserved_quantity' => 0],
    );

    return $product;
}

/**
 * Locação criada pela rota da tela (mesmo caminho do formulário), 1 item com o valor total informado.
 *
 * @return array{0: CommercialDocument, 1: Product, 2: Warehouse}
 */
function lotBRental(string $start, string $end, float $total, string $status = 'approved'): array
{
    $warehouse = lotBWarehouse();
    $product = lotBProduct($warehouse);
    $existing = CommercialDocument::query()->pluck('id');

    test()->post(route('commercial.rentals.store'), [
        'partner_id' => Partner::query()->where('is_client', true)->value('id'),
        'warehouse_id' => $warehouse->id,
        'start_date' => $start,
        'end_date' => $end,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => $total]],
    ])->assertSessionHasNoErrors();

    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();
    $rental->update(['status' => $status]);

    return [$rental->fresh(), $product, $warehouse];
}

/**
 * @return list<array{0: string, 1: string, 2: string, 3: float, 4: string}>
 */
function lotBCycles(CommercialDocument $rental): array
{
    return $rental->billingCycles()->orderBy('cycle_number')->get()
        ->map(fn (BillingCycle $cycle) => [
            $cycle->period_start->toDateString(),
            $cycle->period_end->toDateString(),
            $cycle->due_date->toDateString(),
            (float) $cycle->amount,
            (string) $cycle->status,
        ])
        ->all();
}

function lotBShip(CommercialDocument $rental, Product $product, Warehouse $warehouse, string $date): void
{
    app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => $date.' 09:00:00',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);
}

function lotBReturn(CommercialDocument $rental, Product $product, Warehouse $warehouse, string $date): void
{
    app(ReturnService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'returned_at' => $date.' 16:00:00',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'condition' => 'good']],
    ]);
}

function lotBPeriodModel(string $model): void
{
    app(TenantSettingService::class)->syncRentalBillingSettings(['period_model' => $model]);
}

test('QA2-COM-067: vigência de 71 dias vira ciclos de 30 + 30 + 11 dias com pro rata e sem recorrência depois do fim', function () {
    [$rental] = lotBRental('2026-12-20', '2027-02-28', 266.00);

    expect(lotBCycles($rental))->toBe([
        ['2026-12-20', '2027-01-18', '2027-01-19', 112.39, 'pending'],
        ['2027-01-19', '2027-02-17', '2027-02-18', 112.40, 'pending'],
        ['2027-02-18', '2027-02-28', '2027-03-01', 41.21, 'pending'],
    ])->and(round(array_sum(array_column(lotBCycles($rental), 3)), 2))->toBe(266.00);

    $rental->billingCycles()->update(['status' => 'invoiced']);

    expect(app(BillingCycleGeneratorService::class)->appendNextCycle($rental->fresh()))->toBeNull()
        ->and(app(BillingRecurringService::class)->ensureUpcomingCycles($rental->fresh()))->toBe(0)
        ->and($rental->billingCycles()->count())->toBe(3);
});

test('QA2-COM-068: período e vencimento do ciclo ficam dentro da vigência, mesmo em contrato curto ou futuro', function () {
    [$short] = lotBRental('2026-12-15', '2026-12-18', 64.80);
    [$future] = lotBRental('2027-02-13', '2027-02-20', 80.00);

    expect(lotBCycles($short))->toBe([['2026-12-15', '2026-12-18', '2026-12-19', 64.80, 'pending']])
        ->and(lotBCycles($future))->toBe([['2027-02-13', '2027-02-20', '2027-02-21', 80.00, 'pending']]);
});

test('RN-REC-06/07: modelo saída até volta começa a cobrar no envio e o envio recalcula os ciclos futuros', function () {
    lotBPeriodModel(TenantSettingService::RENTAL_BILLING_PERIOD_SHIPMENT_RETURN);
    [$rental, $product, $warehouse] = lotBRental('2026-12-20', '2027-02-28', 266.00);

    $this->travelTo('2026-12-22 09:00:00');
    lotBShip($rental, $product, $warehouse, '2026-12-22');

    expect(lotBCycles($rental))->toBe([
        ['2026-12-22', '2027-01-20', '2027-01-21', 112.39, 'pending'],
        ['2027-01-21', '2027-02-19', '2027-02-20', 112.40, 'pending'],
        ['2027-02-20', '2027-02-28', '2027-03-01', 33.72, 'pending'],
    ])->and(Activity::query()->where('subject_id', $rental->id)->where('description', 'Ciclos de cobrança recalculados pelo envio')->exists())->toBeTrue();
});

test('RN-REC-08 e QA2-COM-074: devolução antecipada encurta o ciclo (pro rata) e não toca no ciclo já faturado', function () {
    lotBPeriodModel(TenantSettingService::RENTAL_BILLING_PERIOD_SHIPMENT_RETURN);
    [$rental, $product, $warehouse] = lotBRental('2026-12-20', '2027-02-28', 266.00);

    $this->travelTo('2026-12-20 09:00:00');
    lotBShip($rental, $product, $warehouse, '2026-12-20');
    $invoiced = $rental->billingCycles()->where('cycle_number', 1)->sole();
    $invoiced->update(['status' => 'invoiced']);
    $invoicedUpdatedAt = $invoiced->fresh()->updated_at->toDateTimeString();

    $this->travelTo('2027-01-25 17:00:00');
    lotBReturn($rental, $product, $warehouse, '2027-01-25');

    expect(lotBCycles($rental))->toBe([
        ['2026-12-20', '2027-01-18', '2027-01-19', 112.39, 'invoiced'],
        ['2027-01-19', '2027-01-25', '2027-01-26', 26.23, 'pending'],
    ])->and($invoiced->fresh()->updated_at->toDateTimeString())->toBe($invoicedUpdatedAt)
        ->and((string) ($rental->fresh()->status->value ?? $rental->fresh()->status))->toBe('completed');
});

test('RN-REC-06/07: modelo datas do contrato cobra a vigência inteira mesmo com envio antecipado e devolução antes do fim', function () {
    [$rental, $product, $warehouse] = lotBRental('2026-12-15', '2026-12-18', 64.80);

    lotBShip($rental, $product, $warehouse, '2026-12-14');
    lotBReturn($rental, $product, $warehouse, '2026-12-14');

    expect(lotBCycles($rental))->toBe([['2026-12-15', '2026-12-18', '2026-12-19', 64.80, 'pending']]);
});

test('RN-REC-06/07: entrega até coleta não é oferecida (o sistema não registra essas datas) e a configuração cai no padrão', function () {
    $this->put(route('settings.general.update'), ['rental_billing_period_model' => 'delivery_collection'])
        ->assertSessionHasErrors('rental_billing_period_model');

    expect(app(TenantSettingService::class)->normalizeRentalBillingPeriodModel('delivery_collection'))->toBe('contract')
        ->and(app(TenantSettingService::class)->rentalBillingSettings())->toBe(['period_model' => 'contract', 'renewal_mode' => 'extend']);

    $this->put(route('settings.general.update'), ['rental_billing_period_model' => 'shipment_return', 'rental_renewal_mode' => 'addendum'])
        ->assertSessionHasNoErrors();

    expect(app(TenantSettingService::class)->rentalBillingSettings())->toBe(['period_model' => 'shipment_return', 'renewal_mode' => 'addendum']);
});

test('QA2-COM-069: locação devolvida e encerrada continua com o ciclo dos dias usados faturável', function () {
    lotBPeriodModel(TenantSettingService::RENTAL_BILLING_PERIOD_SHIPMENT_RETURN);
    [$rental, $product, $warehouse] = lotBRental('2026-12-14', '2026-12-31', 180.00);

    lotBShip($rental, $product, $warehouse, '2026-12-14');
    $this->travelTo('2026-12-18 17:00:00');
    lotBReturn($rental, $product, $warehouse, '2026-12-18');

    $cycle = $rental->billingCycles()->sole();

    expect((string) ($rental->fresh()->status->value ?? $rental->fresh()->status))->toBe('completed')
        ->and(lotBCycles($rental))->toBe([['2026-12-14', '2026-12-18', '2026-12-19', 50.00, 'pending']])
        ->and(BillingCycleBillability::blockingReason($cycle))->toBeNull()
        ->and(BillingCycleBillability::scopePendingBillable(BillingCycle::query())->whereKey($cycle->id)->exists())->toBeTrue();
});

test('QA2-COM-069: locação encerrada sem ciclo pode ter a cobrança dos dias usados programada', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $warehouse = lotBWarehouse();
    $product = lotBProduct($warehouse);

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => Partner::query()->where('is_client', true)->value('id'),
        'warehouse_id' => $warehouse->id,
        'start_date' => '2026-12-10',
        'end_date' => '2026-12-13',
        'billing_next_due_date' => '',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 40]],
    ])->assertSessionHasNoErrors();

    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();
    $rental->update(['status' => 'completed']);

    $this->put(route('commercial.rentals.billing-schedule', $rental), ['billing_frequency' => '1 month'])
        ->assertSessionHasNoErrors();

    expect(lotBCycles($rental))->toBe([['2026-12-10', '2026-12-13', '2026-12-14', 40.00, 'pending']])
        ->and(BillingCycleBillability::isBillable($rental->billingCycles()->sole()))->toBeTrue();
});

test('QA2-COM-072: renovar estende a data, recalcula só os ciclos não faturados e devolve a locação a Ativo', function () {
    [$rental] = lotBRental('2026-12-14', '2027-01-13', 310.00, 'renewing');
    $rental->billingCycles()->where('cycle_number', 1)->update(['status' => 'invoiced']);

    $this->post(route('commercial.rentals.renew', $rental), ['end_date' => '2027-02-12'])->assertSessionHasNoErrors();

    $fresh = $rental->fresh();

    expect((string) ($fresh->status->value ?? $fresh->status))->toBe('active')
        ->and($fresh->end_date->toDateString())->toBe('2027-02-12')
        ->and((float) $fresh->total)->toBe(610.0)
        ->and($fresh->metadata['renewals'][0]['mode'])->toBe('extend')
        ->and($fresh->metadata['renewals'][0]['previous_end_date'])->toBe('2027-01-13')
        ->and($fresh->metadata)->not->toHaveKey('original_contract')
        ->and(lotBCycles($fresh))->toBe([
            ['2026-12-14', '2027-01-12', '2027-01-13', 300.00, 'invoiced'],
            ['2027-01-13', '2027-02-11', '2027-02-12', 300.00, 'pending'],
            ['2027-02-12', '2027-02-12', '2027-02-13', 10.00, 'pending'],
        ])
        ->and($fresh->commitments()->whereDate('end_date', '2027-02-12')->exists())->toBeTrue();
});

test('QA2-COM-072: em modo aditivo, renovar registra o termo aditivo e preserva os termos do contrato assinado', function () {
    app(TenantSettingService::class)->syncRentalBillingSettings(['renewal_mode' => TenantSettingService::RENTAL_RENEWAL_ADDENDUM]);
    [$rental] = lotBRental('2026-12-14', '2027-01-13', 310.00, 'active');

    $this->post(route('commercial.rentals.renew', $rental), ['end_date' => '2027-02-12', 'amount' => 450, 'notes' => 'Obra prorrogada'])
        ->assertSessionHasNoErrors();

    $fresh = $rental->fresh();

    expect((string) ($fresh->status->value ?? $fresh->status))->toBe('active')
        ->and((float) $fresh->total)->toBe(760.0)
        ->and($fresh->metadata['original_contract']['end_date'])->toBe('2027-01-13')
        ->and((float) $fresh->metadata['original_contract']['total'])->toBe(310.0)
        ->and($fresh->metadata['renewals'][0]['addendum_number'])->toBe(1)
        ->and((float) $fresh->metadata['renewals'][0]['extension_amount'])->toBe(450.0)
        ->and(round(array_sum(array_column(lotBCycles($fresh), 3)), 2))->toBe(760.0)
        ->and(Activity::query()->where('subject_id', $rental->id)->where('description', 'like', 'Termo aditivo nº 1%')->exists())->toBeTrue();
});

test('QA2-COM-072: a situação "Em renovação" não é mais escolhida à mão e a data nova precisa ser posterior ao fim', function () {
    [$rental] = lotBRental('2026-12-14', '2027-01-13', 310.00, 'active');

    $this->post(route('commercial.rentals.transition', $rental), ['status' => 'renewing'])->assertSessionHasErrors('status');
    $this->post(route('commercial.rentals.renew', $rental), ['end_date' => '2027-01-10'])->assertSessionHasErrors('end_date');

    expect((string) ($rental->fresh()->status->value ?? $rental->fresh()->status))->toBe('active')
        ->and($rental->fresh()->end_date->toDateString())->toBe('2027-01-13');
});
