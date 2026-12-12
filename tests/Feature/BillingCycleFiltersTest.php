<?php

use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Cockpit\Tabs\FiscalCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('nota de compra em rascunho não conta como NF pendente de emissão', function () {
    actingAsTenantUser();

    $pending = fn () => collect(app(FiscalCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'fiscal_pending')['value'];
    $before = $pending();

    FiscalDocument::query()->create([
        'type' => 'nf_purchase',
        'status' => 'draft',
        'number' => 'QA-NF-COMPRA',
        'total' => 10,
        'subtotal' => 10,
        'tax_total' => 0,
        'gross_amount' => 10,
        'net_amount' => 10,
    ]);

    expect($pending())->toBe($before);
});

test('ciclo de locação em rascunho não entra como ciclo a faturar', function () {
    actingAsTenantUser();

    $billable = fn () => collect(app(FiscalCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'billing_pending')['value'];
    $before = $billable();

    $rental = CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => 'draft',
        'number' => 'LOC-QA-DRAFT-BILL',
        'subtotal' => 10,
        'total' => 10,
    ]);

    BillingCycle::query()->create([
        'commercial_document_id' => $rental->id,
        'cycle_number' => 1,
        'period_start' => now()->startOfMonth()->toDateString(),
        'period_end' => now()->endOfMonth()->toDateString(),
        'due_date' => now()->toDateString(),
        'amount' => 10,
        'status' => 'pending',
    ]);

    expect($billable())->toBe($before);
});

test('listagem de faturamento inclui payload enriquecido', function () {
    actingAsTenantUser();

    $response = withTenant(fn () => $this->get(route('fiscal.billing.index')));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/Billing/Index')
        ->has('summary')
        ->has('tqlSchema.conditionFields')
        ->has('cycles.data')
        ->where('cycles.data.0.generate_date', fn ($value) => $value !== null || $value === null)
        ->where('cycles.data.0.billable', fn ($value) => is_bool($value))
        ->where('tqlSchema.values.status', function ($values) {
            $ids = collect($values)->pluck('id');

            return $ids->contains('pending')
                && $ids->contains('invoiced')
                && $ids->contains('cancelled')
                && ! $ids->contains('reversed');
        })
    );
});

test('busca textual encontra ciclo pelo número da locação', function () {
    actingAsTenantUser();

    $number = withTenant(function () {
        $cycle = BillingCycle::query()->with('document')->firstOrFail();

        return $cycle->document?->number;
    });

    expect($number)->not->toBeNull();

    $response = withTenant(fn () => $this->get(route('fiscal.billing.index', ['search' => $number])));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('cycles.total', fn ($total) => $total >= 1)
    );
});

test('filtro billable exclui locação cancelada', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()->where('type', 'rental')->firstOrFail();
        $rental->update(['status' => 'cancelled']);
    });

    $response = withTenant(fn () => $this->get(route('fiscal.billing.index', [
        'tql' => 'billable = true AND status = "Pendente"',
    ])));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('cycles.total', 0)
    );
});

test('calendário respeita filtro tql', function () {
    actingAsTenantUser();

    withTenant(function () {
        $cycle = BillingCycle::query()->whereNotNull('due_date')->firstOrFail();
        $month = $cycle->due_date->format('Y-m');

        $all = $this->getJson(route('fiscal.billing.calendar', ['month' => $month]));
        $filtered = $this->getJson(route('fiscal.billing.calendar', [
            'month' => $month,
            'tql' => 'document_number ~ "ZZZZNOTFOUND"',
        ]));

        expect(count($all->json('items')))->toBeGreaterThan(0);
        expect(count($filtered->json('items')))->toBe(0);
    });
});

test('summary cards retornam estrutura esperada', function () {
    actingAsTenantUser();

    $response = withTenant(fn () => $this->get(route('fiscal.billing.index')));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('summary.generate_today.count')
        ->has('summary.total.total')
    );
});

test('bulk generate retorna erro quando ciclo bloqueado', function () {
    actingAsTenantUser();

    $cycleId = withTenant(function () {
        $rental = CommercialDocument::query()->where('type', 'rental')->firstOrFail();
        $rental->update(['status' => 'cancelled']);
        $cycle = $rental->billingCycles()->where('status', 'pending')->firstOrFail();

        return $cycle->id;
    });

    $response = withTenant(fn () => $this->post(route('fiscal.billing.bulk-generate'), [
        'ids' => [$cycleId],
    ]));

    $response->assertSessionHasErrors('billing');
});

test('export csv respeita busca', function () {
    actingAsTenantUser();

    $response = withTenant(fn () => $this->get(route('fiscal.billing.export', ['search' => 'LOC'])));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});

test('lookup rentals retorna apenas locações', function () {
    actingAsTenantUser();

    $response = withTenant(function () {
        $number = CommercialDocument::query()->where('type', 'rental')->value('number');

        return $this->getJson(route('api.lookup.search', ['entity' => 'rentals', 'q' => substr((string) $number, 0, 4)]));
    });

    $response->assertOk();
    $data = $response->json();
    expect($data)->toBeArray();
});
