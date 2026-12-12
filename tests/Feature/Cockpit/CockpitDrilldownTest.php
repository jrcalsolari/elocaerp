<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Services\Commercial\CommercialListDashboard;
use App\Support\Status\StatusDefinitionJoin;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function cockpitGeralWidget(string $key): array
{
    $payload = app(CockpitTabRegistry::class)->metrics('geral');

    return collect($payload['widgets'])->firstWhere('key', $key) ?? [];
}

test('drill-down de visitas hoje retorna listRoute field.visits', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'field_visits_today'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.listRoute', 'field.visits.index')
        ->where('drilldown.listParams.preset', 'today')
        ->has('drilldown.columns')
        ->has('drilldown.rows')
    );
});

test('drill-down financeiro retorna colunas e listRoute', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'receivable_overdue'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('drilldown.title')
        ->has('drilldown.columns')
        ->has('drilldown.rows')
        ->where('drilldown.listRoute', 'financial.titles.receivable')
        ->where('drilldown.listParams.summary_card', 'overdue')
    );
});

test('drill-down de O.S. vencidas retorna estrutura esperada', function () {
    actingAsTenantUser();

    withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'number' => 'OS-COCKPIT-1',
            'status' => 'open',
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'priority' => 'high',
            'entry_at' => now(),
            'due_at' => now()->subDay(),
            'subtotal' => 100,
            'total' => 100,
        ]);
    });

    $response = $this->get(route('cockpit.drilldown', 'os_overdue'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'os_overdue')
        ->where('drilldown.listRoute', 'operation.service-orders.index')
        ->has('drilldown.rows')
    );
});

test('escopo de drill-down inválido retorna erro', function () {
    actingAsTenantUser();

    $this->get(route('cockpit.drilldown', 'escopo_invalido'))->assertNotFound();
});

test('a receber hoje: KPI e drilldown usam o mesmo filtro de status e vencimento', function () {
    actingAsTenantUser();

    $before = cockpitGeralWidget('receivable_today');
    $beforeValue = (float) ($before['value'] ?? 0);
    $beforeCount = (int) ($before['count'] ?? 0);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'open',
        'description' => 'QA-COCKPIT-REC-TODAY',
        'amount' => 12.34,
        'due_date' => now()->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'paid',
        'description' => 'QA-COCKPIT-REC-PAID-TODAY',
        'amount' => 99.00,
        'due_date' => now()->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'open',
        'description' => 'QA-COCKPIT-REC-TOMORROW',
        'amount' => 50.00,
        'due_date' => now()->addDay()->toDateString(),
    ]);

    $after = cockpitGeralWidget('receivable_today');
    expect(round((float) ($after['value'] ?? 0), 2))->toBe(round($beforeValue + 12.34, 2));
    expect((int) ($after['count'] ?? 0))->toBe($beforeCount + 1);

    $response = $this->get(route('cockpit.drilldown', 'receivable_due_today'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'receivable_due_today')
        ->where('drilldown.rows', function ($rows) {
            $descriptions = collect($rows)->pluck('description');

            return $descriptions->contains('QA-COCKPIT-REC-TODAY')
                && ! $descriptions->contains('QA-COCKPIT-REC-PAID-TODAY')
                && ! $descriptions->contains('QA-COCKPIT-REC-TOMORROW')
                && collect($rows)->firstWhere('description', 'QA-COCKPIT-REC-TODAY')['status'] === 'Em aberto';
        })
    );
});

test('locações ativas: drilldown aplica TQL e lista as mesmas do KPI', function () {
    actingAsTenantUser();

    $beforeCount = (int) (cockpitGeralWidget('active_rentals')['value'] ?? 0);

    foreach (['draft', 'approved', 'partially_shipped', 'completed'] as $index => $status) {
        CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'number' => 'QA-LOC-OTHER-'.$index,
            'status' => $status,
            'total' => 100,
        ]);
    }

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'number' => 'QA-LOC-ACTIVE-A',
        'status' => 'active',
        'total' => 200,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'number' => 'QA-LOC-ACTIVE-B',
        'status' => 'active',
        'total' => 300,
    ]);

    expect((int) (cockpitGeralWidget('active_rentals')['value'] ?? 0))->toBe($beforeCount + 2);

    $response = $this->get(route('cockpit.drilldown', 'active_rentals'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.title', 'Locações ativas')
        ->where('drilldown.rows', function ($rows) {
            $numbers = collect($rows)->pluck('number');
            $statuses = collect($rows)->pluck('status')->unique()->values();
            $activeLabel = StatusDefinitionJoin::labelFor(EntityType::Rental, 'active');

            return $numbers->contains('QA-LOC-ACTIVE-A')
                && $numbers->contains('QA-LOC-ACTIVE-B')
                && ! $numbers->contains('QA-LOC-OTHER-0')
                && ! $numbers->contains('QA-LOC-OTHER-2')
                && $statuses->every(fn ($status) => $status === $activeLabel);
        })
    );
});

test('aba geral expoe vencidos e a vencer 7 dias sem misturar com hoje', function () {
    actingAsTenantUser();

    $beforeOverdue = (float) (cockpitGeralWidget('receivable_overdue')['value'] ?? 0);
    $beforeToday = (float) (cockpitGeralWidget('receivable_today')['value'] ?? 0);
    $beforeUpcoming7d = (float) (cockpitGeralWidget('receivable_upcoming_7d')['value'] ?? 0);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'open',
        'description' => 'QA-COCKPIT-REC-OVERDUE',
        'amount' => 77.70,
        'due_date' => now()->subDays(3)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'open',
        'description' => 'QA-COCKPIT-REC-IN-3D',
        'amount' => 33.30,
        'due_date' => now()->addDays(3)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'status' => 'open',
        'description' => 'QA-COCKPIT-REC-IN-20D',
        'amount' => 999.00,
        'due_date' => now()->addDays(20)->toDateString(),
    ]);

    $overdue = cockpitGeralWidget('receivable_overdue');
    $today = cockpitGeralWidget('receivable_today');
    $upcoming7d = cockpitGeralWidget('receivable_upcoming_7d');

    expect($overdue['format'])->toBe('money')
        ->and($today['format'])->toBe('money')
        ->and($upcoming7d['format'])->toBe('money')
        ->and(round((float) $overdue['value'], 2))->toBe(round($beforeOverdue + 77.70, 2))
        ->and(round((float) $today['value'], 2))->toBe(round($beforeToday, 2))
        ->and(round((float) $upcoming7d['value'], 2))->toBe(round($beforeUpcoming7d + 33.30, 2));
});

test('drill-down receber 7 dias alinha listParams ao KPI', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'receivable_upcoming_7d'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'receivable_upcoming_7d')
        ->where('drilldown.listRoute', 'financial.titles.receivable')
        ->where('drilldown.listParams.period', 'custom')
        ->where('drilldown.listParams.period_start', now()->addDay()->toDateString())
        ->where('drilldown.listParams.period_end', now()->addDays(7)->toDateString())
    );
});

test('drill-down estoque zerado envia TQL para listagem', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'stock_zero'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'stock_zero')
        ->where('drilldown.listRoute', 'stock.index')
        ->where('drilldown.listParams.tql', 'quantity <= 0')
    );
});

test('locação ativa com fim vencido aparece no painel e no drill-down', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'number' => 'LOC-QA-LATE',
        'status' => 'active',
        'start_date' => now()->subMonth()->toDateString(),
        'end_date' => now()->subDay()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $overdue = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Rental)
        ->where('status', 'active')
        ->whereNotNull('end_date')
        ->whereDate('end_date', '<', now()->toDateString())
        ->count();

    expect($overdue)->toBeGreaterThan(0);

    $insight = collect(app(CommercialListDashboard::class)->rentals()['insights'])
        ->firstWhere('title', 'Fim vencido');

    $expected = $overdue === 1
        ? '1 locação ativa já passou da data de fim.'
        : $overdue.' locações ativas já passaram da data de fim.';

    expect($insight['body'] ?? '')->toBe($expected);

    $response = $this->get(route('cockpit.drilldown', 'rentals_overdue'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'rentals_overdue')
        ->where('drilldown.listRoute', 'commercial.rentals.index')
        ->where('drilldown.listParams.tql', 'status = "active" AND end_date < "'.now()->toDateString().'"')
        ->where('drilldown.rows', fn ($rows) => count($rows) === min($overdue, 20))
    );
});

test('drill-down locações vencendo inclui janela de 7 dias no TQL', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'rentals_expiring'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'rentals_expiring')
        ->where('drilldown.listRoute', 'commercial.rentals.index')
        ->where('drilldown.listParams.tql', fn ($tql) => str_contains($tql, 'end_date >=')
            && str_contains($tql, 'end_date <=')
            && str_contains($tql, 'status = "active"'))
    );
});

test('drill-down propostas abertas aponta para listagem typed index', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.drilldown', 'open_proposals'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.listRoute', 'commercial.proposals.index')
        ->where('drilldown.listParams.tql', 'status IN ("draft", "open", "pending", "sent", "negotiating")')
    );
});

test('drill-down devoluções em aberto alinha listParams ao KPI', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::SaleReturn,
        'number' => 'QA-RET-OPEN',
        'status' => 'approved',
        'total' => 150,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::SaleReturn,
        'number' => 'QA-RET-DONE',
        'status' => 'completed',
        'total' => 200,
    ]);

    $response = $this->get(route('cockpit.drilldown', 'sale_returns'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('drilldown.scope', 'sale_return')
        ->where('drilldown.listRoute', 'operation.returns.index')
        ->where('drilldown.listParams.tql', 'status NOT IN ("cancelled", "completed")')
        ->where('drilldown.rows', function ($rows) {
            $numbers = collect($rows)->pluck('number');

            return $numbers->contains('QA-RET-OPEN')
                && ! $numbers->contains('QA-RET-DONE');
        })
    );
});

test('listagem de propostas filtra por tipo proposal', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Proposal,
        'number' => 'QA-PRO-DRILL',
        'status' => 'open',
        'total' => 100,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'number' => 'QA-LOC-NOT-PRO',
        'status' => 'active',
        'total' => 200,
    ]);

    $response = $this->get(route('commercial.proposals.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('items.data')
        ->where('items.data', function ($rows) {
            $numbers = collect($rows)->pluck('number');

            return $numbers->contains('QA-PRO-DRILL')
                && ! $numbers->contains('QA-LOC-NOT-PRO');
        })
    );
});

test('drill-down dos números do cockpit usa o mesmo recorte do card', function () {
    actingAsTenantUser();

    $start = now()->subDays(29)->toDateString();
    $end = now()->toDateString();
    $next = now()->addDay()->toDateString();

    $rentals = $this->get(route('cockpit.drilldown', ['scope' => 'rentals_new', 'period' => '30d']));
    $rentals->assertOk();
    $rentals->assertInertia(fn ($page) => $page
        ->where('drilldown.listRoute', 'commercial.rentals.index')
        ->where('drilldown.listParams.tql', 'status != "cancelled" AND created_at >= "'.$start.'" AND created_at < "'.$next.'"')
    );

    $billing = $this->get(route('cockpit.drilldown', ['scope' => 'receivable_issued', 'period' => '30d']));
    $billing->assertOk();
    $billing->assertInertia(fn ($page) => $page
        ->where('drilldown.listRoute', 'financial.titles.receivable')
        ->where('drilldown.listParams.tql', fn ($tql) => str_contains((string) $tql, 'issue_date >= "'.$start.'" AND issue_date <= "'.$end.'"'))
    );

    $orders = $this->get(route('cockpit.drilldown', 'os_open'));
    $orders->assertOk();
    $orders->assertInertia(fn ($page) => $page
        ->where('drilldown.listRoute', 'operation.service-orders.index')
        ->where('drilldown.listParams.tql', 'status IN ("open", "in_progress", "waiting_parts")')
    );

    $renewing = $this->get(route('cockpit.drilldown', 'rentals_renewing'));
    $renewing->assertOk();
    $renewing->assertInertia(fn ($page) => $page
        ->where('drilldown.listParams.tql', 'status = "renewing"')
    );
});

test('drill-down da frota lista só os equipamentos da situação', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));

    withTenant(function () use ($product, $assetTypeId) {
        Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => $assetTypeId,
            'serial_number' => 'FROTA-DISP-'.uniqid(),
            'asset_tag' => 'PAT-DISP-QA',
            'status' => 'available',
        ]);
        Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => $assetTypeId,
            'serial_number' => 'FROTA-MAN-'.uniqid(),
            'asset_tag' => 'PAT-MAN-QA',
            'status' => 'maintenance',
        ]);
    });

    $availableCount = withTenant(fn () => Asset::query()->where('status', 'available')->count());

    $available = $this->get(route('cockpit.drilldown', 'assets_available'));
    $available->assertOk();
    $available->assertInertia(fn ($page) => $page
        ->where('drilldown.title', 'Equipamentos disponíveis')
        ->where('drilldown.total', $availableCount)
        ->where('drilldown.rows', function ($rows) {
            $tags = collect($rows)->pluck('asset_tag');

            return collect($rows)->every(fn ($row) => $row['status'] === 'Disponível')
                && ! $tags->contains('PAT-MAN-QA');
        })
    );

    $maintenance = $this->get(route('cockpit.drilldown', 'assets_maintenance'));
    $maintenance->assertOk();
    $maintenance->assertInertia(fn ($page) => $page
        ->where('drilldown.title', 'Equipamentos em manutenção')
        ->where('drilldown.rows', fn ($rows) => collect($rows)->pluck('asset_tag')->contains('PAT-MAN-QA'))
    );
});

test('drill-down de movimentações da semana abre a listagem dos últimos 7 dias', function () {
    actingAsTenantUser();

    $this->get(route('cockpit.drilldown', 'stock_movements_week'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('drilldown.listRoute', 'stock.movements.index')
            ->where('drilldown.listParams.tql', 'created_at >= last7days()')
        );
});

test('filtro de tipo da movimentação usa os tipos gravados no saldo', function () {
    actingAsTenantUser();

    $this->get(route('stock.movements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tqlSchema.values.type', function ($values) {
                $ids = collect($values)->pluck('id');

                return $ids->contains('entry')
                    && $ids->contains('exit')
                    && $ids->contains('transfer_in')
                    && $ids->contains('transfer_out')
                    && ! $ids->contains('in')
                    && ! $ids->contains('out')
                    && ! $ids->contains('transfer');
            })
        );
});

test('saldo zerado de serviço não entra no cockpit de estoque', function () {
    actingAsTenantUser();

    $before = collect(app(CockpitTabRegistry::class)->metrics('estoque')['widgets'])
        ->firstWhere('key', 'stock_zero')['value'] ?? 0;

    $warehouse = Warehouse::query()->where('active', true)->first();
    $product = Product::query()->create([
        'sku' => 'SRV-EST-'.substr(uniqid(), -6),
        'name' => 'Serviço sem saldo de venda',
        'is_service' => true,
        'sale_enabled' => false,
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => false,
        'status' => 'active',
        'sale_price' => 10,
        'unit' => 'UN',
    ]);

    StockBalance::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 0,
        'reserved_quantity' => 0,
    ]);

    $after = collect(app(CockpitTabRegistry::class)->metrics('estoque')['widgets'])
        ->firstWhere('key', 'stock_zero')['value'] ?? 0;

    expect($after)->toBe($before);
});
