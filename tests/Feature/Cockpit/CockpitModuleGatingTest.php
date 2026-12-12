<?php

use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Services\Organization\TenantSettingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\DemoTenantDatabase;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

afterEach(function () {
    if (DemoTenantDatabase::hasSeedSnapshot()) {
        DemoTenantDatabase::restoreSeedSnapshot();
    }
});

/**
 * @param  list<string>  $modules
 */
function cockpitOnlyModules(array $modules): void
{
    app(TenantSettingService::class)->set(CompanyModuleCatalog::COMPANY_MODULES, $modules);
}

test('aba geral não traz widgets nem gráficos de módulos não contratados', function () {
    cockpitOnlyModules([CompanyModuleCatalog::MODULE_TICKETS]);

    $payload = app(CockpitTabRegistry::class)->metrics('geral');
    $widgetKeys = collect($payload['widgets'])->pluck('key');
    $charts = collect($payload['charts'])->keyBy('id');

    expect($widgetKeys)->not->toContain('receivable_overdue')
        ->and($widgetKeys)->not->toContain('payable_today')
        ->and($widgetKeys)->not->toContain('active_rentals')
        ->and($widgetKeys)->not->toContain('open_shipments')
        ->and($widgetKeys)->toContain('partners_count')
        ->and($charts->keys())->not->toContain('cashflow')
        ->and($charts->keys())->not->toContain('general_sales_6m')
        ->and($charts->keys())->not->toContain('general_top_products_rentals')
        ->and($charts->keys())->not->toContain('general_cost_center_open')
        ->and($charts->keys())->toContain('general_tickets_14d')
        ->and($charts['operational_mix']['categories'] ?? null)->toBe(['Chamados']);
});

test('empresa sem restrição de módulos continua vendo tudo na aba geral', function () {
    $payload = app(CockpitTabRegistry::class)->metrics('geral');

    expect(collect($payload['widgets'])->pluck('key'))->toContain('receivable_overdue', 'active_rentals')
        ->and(collect($payload['charts'])->pluck('id'))->toContain('cashflow', 'general_sales_6m', 'general_os_6m');
});

test('resumo do cockpit não fala de receita nem títulos vencidos sem financeiro', function () {
    cockpitOnlyModules([CompanyModuleCatalog::MODULE_TICKETS]);

    $response = $this->get(route('cockpit.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('tabPayload.overview.summary.bullets', fn ($bullets) => collect($bullets)
            ->every(fn (string $bullet) => ! str_contains($bullet, 'receita') && ! str_contains($bullet, 'vencido') && ! str_contains($bullet, 'recebimentos')))
        ->where('tabPayload.overview.summary.highlights', fn ($highlights) => collect($highlights)->pluck('id')->all() === ['attention'])
    );
});

test('drill-down de módulo não contratado responde 404', function () {
    cockpitOnlyModules([CompanyModuleCatalog::MODULE_SALES]);

    $this->get(route('cockpit.drilldown', 'active_rentals'))->assertNotFound();
    $this->get(route('cockpit.drilldown', 'receivable_overdue'))->assertNotFound();
    $this->get(route('cockpit.drilldown', 'sales_month'))->assertOk();
});

test('catálogo de drill-downs só lista indicadores dos módulos contratados', function () {
    cockpitOnlyModules([CompanyModuleCatalog::MODULE_SALES]);

    $scopes = collect(app(CockpitDrilldownService::class)->scopeCatalog())->pluck('scope');

    expect($scopes)->toContain('sales_month', 'stock_zero', 'partners_count')
        ->and($scopes)->not->toContain('active_rentals', 'receivable_overdue', 'tickets_open', 'os_open');
});
