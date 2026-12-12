<?php

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Services\Commercial\CommercialDocumentSummaryService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function createCommercialListDoc(CommercialDocumentType $type, string $status, float $total): CommercialDocument
{
    return CommercialDocument::query()->create([
        'type' => $type,
        'status' => $status,
        'number' => strtoupper($type->value).'-CHIP-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => $total,
        'total' => $total,
    ]);
}

test('listagem de orçamentos envia chips com situações reais do catálogo', function () {
    actingAsTenantUser();

    $draft = withTenant(fn () => createCommercialListDoc(CommercialDocumentType::Quotation, 'draft', 80));
    $done = withTenant(fn () => createCommercialListDoc(CommercialDocumentType::Quotation, 'completed', 40));

    $response = $this->get(route('commercial.quotations.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->has('summary.draft.count')
        ->has('summary.pending.count')
        ->has('summary.approved.count')
        ->has('summary.completed.count')
        ->has('summary.cancelled.count')
        ->has('summary.total.count')
        ->missing('summary.open')
        ->has('dashboard.kpis', 4)
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
        ->where('summary.draft.count', fn ($count) => $count >= 1)
        ->where('summary.completed.count', fn ($count) => $count >= 1)
    );

    $filtered = $this->get(route('commercial.quotations.index', ['summary_card' => 'draft']));

    $filtered->assertOk();
    $filtered->assertInertia(fn ($page) => $page->where('filters.summary_card', 'draft'));

    $rows = collect($filtered->original->getData()['page']['props']['items']['data']);

    expect($rows->pluck('id'))->toContain($draft->id)
        ->and($rows->pluck('id'))->not->toContain($done->id)
        ->and($rows->every(fn (array $row) => ($row['status'] ?? null) === 'draft'))->toBeTrue();
});

test('listagem de locações filtra pelo chip da situação real', function () {
    actingAsTenantUser();

    [$active, $cancelled] = withTenant(function () {
        return [
            createCommercialListDoc(CommercialDocumentType::Rental, 'active', 120),
            createCommercialListDoc(CommercialDocumentType::Rental, 'cancelled', 30),
        ];
    });

    $response = $this->get(route('commercial.rentals.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Commercial/Rentals/Index')
        ->has('summary.draft.count')
        ->has('summary.active.count')
        ->has('summary.completed.count')
        ->has('summary.cancelled.count')
        ->missing('summary.open')
        ->missing('summary.negotiation')
        ->has('dashboard.kpis', 4)
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
    );

    $filtered = $this->get(route('commercial.rentals.index', ['summary_card' => 'active']));
    $rows = collect($filtered->original->getData()['page']['props']['items']['data']);

    expect($rows->pluck('id'))->toContain($active->id)
        ->and($rows->pluck('id'))->not->toContain($cancelled->id)
        ->and($rows->every(fn (array $row) => ($row['status'] ?? null) === 'active'))->toBeTrue();
});

test('listagem de vendas envia chips e preserva cliente no payload', function () {
    actingAsTenantUser();

    $sale = withTenant(fn () => createCommercialListDoc(CommercialDocumentType::Sale, 'draft', 55));

    $response = $this->get(route('operation.sales.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Sales/Index')
        ->has('summary.draft.count')
        ->has('summary.completed.count')
        ->has('summary.cancelled.count')
        ->missing('summary.open')
        ->has('items.data')
        ->has('dashboard.kpis', 4)
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
    );

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    expect($rows->firstWhere('id', $sale->id))->not->toBeNull();
});

test('listagens de compras e O.S. enviam chips das situações reais', function () {
    actingAsTenantUser();

    withTenant(function () {
        createCommercialListDoc(CommercialDocumentType::PurchaseOrder, 'draft', 90);
        createCommercialListDoc(CommercialDocumentType::ServiceOrder, 'open', 70);
    });

    $this->get(route('operation.purchases.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Purchases/Index')
            ->has('summary.draft.count')
            ->has('summary.pending.count')
            ->has('summary.approved.count')
            ->has('summary.cancelled.count')
            ->missing('summary.completed')
            ->missing('summary.open')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
        );

    $this->get(route('operation.service-orders.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/ServiceOrders/Index')
            ->has('summary.open.count')
            ->has('summary.in_progress.count')
            ->has('summary.waiting_parts.count')
            ->has('summary.completed.count')
            ->has('summary.cancelled.count')
            ->missing('summary.draft')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
        );
});

test('serviço de chips usa as chaves reais do catálogo por entidade', function () {
    actingAsTenantUser();

    $service = app(CommercialDocumentSummaryService::class);

    expect($service->chipKeysFor(EntityType::Quotation))->toBe([
        'draft',
        'pending',
        'approved',
        'completed',
        'cancelled',
    ])->and($service->chipKeysFor(EntityType::Rental))->toBe([
        'draft',
        'active',
        'completed',
        'cancelled',
    ])->and($service->chipKeysFor(EntityType::ServiceOrder))->toBe([
        'open',
        'in_progress',
        'waiting_parts',
        'completed',
        'cancelled',
    ]);
});

test('listagem de cotações de compra envia o painel dos últimos 14 dias', function () {
    actingAsTenantUser();

    $this->get(route('operation.purchase-quotes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/PurchaseQuotes/Index')
            ->has('summary.total.count')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
        );
});

test('listagem de trocas e devoluções envia o painel dos últimos 14 dias', function () {
    actingAsTenantUser();

    $this->get(route('operation.returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Returns/Index')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
            ->where('tqlSchema.values.status', function ($values) {
                $rows = collect($values);

                return $rows->pluck('id')->contains('draft')
                    && ! $rows->pluck('id')->contains('active')
                    && ($rows->firstWhere('id', 'completed')['name'] ?? null) === 'Finalizada';
            })
        );
});

test('listagem de envios envia chips sem somar coluna total inexistente', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.shipments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Shipments/Index')
        ->has('summary.total.count')
    );
});
