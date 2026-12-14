<?php

use App\Models\FinancialTitle;
use App\Models\Tenant;
use App\Services\Cockpit\CockpitSparklineService;
use App\Services\Cockpit\CockpitTabRegistry;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'f0011']);
    $this->seed(DatabaseSeeder::class);
});

test('cockpit index renderiza abas e payload inicial da aba geral', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Cockpit/Index')
        ->has('tabs', 13)
        ->has('tabPayload.widgets')
        ->where('tabPayload.tabId', 'geral')
        ->has('tabPayload.overview.kpis')
        ->has('tabPayload.overview.modules', 6)
        ->has('tabPayload.charts')
        ->where('tabPayload.widgets', fn ($widgets) => collect($widgets)->pluck('key')->contains('receivable_overdue')
            && collect($widgets)->pluck('key')->contains('receivable_today')
            && collect($widgets)->pluck('key')->contains('receivable_upcoming_7d')
            && collect($widgets)->pluck('key')->contains('payable_overdue')
            && collect($widgets)->pluck('key')->contains('payable_today')
            && collect($widgets)->pluck('key')->contains('payable_upcoming_7d'))
    );
});

test('cada aba do cockpit retorna widgets e charts via lazy load', function () {
    actingAsTenantUser();

    $registry = app(CockpitTabRegistry::class);

    foreach ($registry->definitions() as $definition) {
        $response = $this->get(route('cockpit.tabs.show', $definition['id']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Cockpit/Index')
            ->where('tabPayload.tabId', $definition['id'])
            ->has('tabPayload.widgets')
            ->has('tabPayload.charts')
            ->has('tabPayload.loadedAt')
            ->where('tabPayload.charts', fn ($charts) => count($charts) >= 8)
        );
    }
});

test('cockpit lazy load de aba nao altera rota index', function () {
    actingAsTenantUser();

    $response = $this->get(route('cockpit.tabs.show', 'financeiro'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Cockpit/Index')
        ->where('tabPayload.tabId', 'financeiro')
        ->has('tabPayload.widgets')
        ->has('tabPayload.charts')
    );
});

test('abas com produtos incluem graficos de produtos', function () {
    actingAsTenantUser();

    $tabsWithProducts = [
        'geral',
        'comercial',
        'vendas',
        'locacoes',
        'estoque',
        'compras',
        'operacao',
        'os',
        'fiscal',
        'atendimentos',
    ];

    foreach ($tabsWithProducts as $tabId) {
        $response = $this->get(route('cockpit.tabs.show', $tabId));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('tabPayload.charts', fn ($charts) => collect($charts)->contains(
                fn ($chart) => str_contains($chart['id'], 'product')
            ))
        );
    }
});

test('aba desconhecida retorna 404 no lazy load', function () {
    actingAsTenantUser();

    $this->get(route('cockpit.tabs.show', 'inexistente'))->assertNotFound();
});

test('redirect legado do painel O.S. aponta para listagem', function () {
    actingAsTenantUser();

    $response = $this->get('/operation/service-orders/panel');

    $response->assertRedirect('/operation/service-orders');
});

test('abas financeiras e comerciais incluem graficos por centro de custo e plano de contas', function () {
    actingAsTenantUser();

    $tabsWithDimensions = [
        'geral',
        'financeiro',
        'comercial',
        'vendas',
        'locacoes',
        'compras',
        'os',
    ];

    foreach ($tabsWithDimensions as $tabId) {
        $response = $this->get(route('cockpit.tabs.show', $tabId));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('tabPayload.charts', fn ($charts) => collect($charts)->contains(
                fn ($chart) => str_contains($chart['id'], 'cost_center')
            ))
            ->where('tabPayload.charts', fn ($charts) => collect($charts)->contains(
                fn ($chart) => str_contains($chart['id'], 'chart_account')
            ))
        );
    }
});

test('aba Campo oculta quando licença Field do tenant é zero', function () {
    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 0]);
    tenancy()->end();
    tenancy()->initialize(Tenant::query()->find('demo'));

    actingAsTenantUser();

    $response = $this->get(route('cockpit.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('tabs', fn ($tabs) => collect($tabs)->pluck('id')->doesntContain('campo'))
    );

    $this->get(route('cockpit.tabs.show', 'campo'))->assertNotFound();

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => null]);
});

test('cockpit sparkline service retorna series de 7 dias', function () {
    actingAsTenantUser();

    $service = app(CockpitSparklineService::class);

    expect($service->receivableDailyTotals())->toHaveCount(7);
    expect($service->payableDailyTotals())->toHaveCount(7);
    expect($service->salesDailyTotals())->toHaveCount(7);
    expect($service->stockMovementsDailyCounts())->toHaveCount(7);
    expect($service->openTicketsDailyCounts(14))->toHaveCount(14);
});

test('sparkline de vencidos desconta o que já foi pago', function () {
    actingAsTenantUser();

    $service = app(CockpitSparklineService::class);
    $before = $service->overdueReceivableDailyTotals(1)[0];

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'partial',
        'description' => 'QA sparkline parcial',
        'amount' => 80,
        'paid_amount' => 30,
        'due_date' => now()->subDay()->toDateString(),
        'issue_date' => now()->subDays(5)->toDateString(),
    ]);

    $after = $service->overdueReceivableDailyTotals(1)[0];

    expect(round($after - $before, 2))->toBe(50.0);
});
