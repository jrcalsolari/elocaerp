<?php

declare(strict_types=1);

use App\Ai\Support\ScreenAgentRegistry;
use App\Authorization\PermissionCatalog;
use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Models\Agent;
use App\Reports\ReportCatalog;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Organization\TenantSettingService;
use App\Support\Automation\AutomationTriggerEventCatalog;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModulePermissions;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\DemoTenantDatabase;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

afterEach(function () {
    if (DemoTenantDatabase::hasSeedSnapshot()) {
        DemoTenantDatabase::restoreSeedSnapshot();
    }
});

/**
 * @param  list<string>  $modules
 */
function restrictCompanyModules(array $modules): void
{
    app(TenantSettingService::class)->set(CompanyModuleCatalog::COMPANY_MODULES, $modules);
}

it('mostra todos os cargos de catálogo para empresa sem restrição de módulos', function () {
    expect(DefaultAgentsCatalog::isAvailableForCompany('cobrador'))->toBeTrue()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('locacao-fim'))->toBeTrue();
});

it('filtra cargos de catálogo pelos módulos contratados', function () {
    restrictCompanyModules(['sales']);

    expect(DefaultAgentsCatalog::isAvailableForCompany('venda-sem-faturamento'))->toBeTrue()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('conferente-vendas'))->toBeTrue()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('estoque-minimo'))->toBeTrue()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('parceiro-incompleto'))->toBeTrue()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('cobrador'))->toBeFalse()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('locacao-fim'))->toBeFalse()
        ->and(DefaultAgentsCatalog::isAvailableForCompany('chamados-sem-responsavel'))->toBeFalse();
});

it('exige locação e nota para o cargo de locação sem documento fiscal', function () {
    restrictCompanyModules(['rentals']);
    expect(DefaultAgentsCatalog::isAvailableForCompany('locacao-sem-nf'))->toBeFalse();

    restrictCompanyModules(['rentals', 'nfse']);
    expect(DefaultAgentsCatalog::isAvailableForCompany('locacao-sem-nf'))->toBeTrue();
});

it('oculta na central cargos e grupos de módulos não contratados, exceto cargos já ligados', function () {
    restrictCompanyModules(['sales']);
    Agent::query()->where('catalog_key', 'locacao-fim')->update(['enabled' => true]);

    $this->get(route('automation.agents.index'))
        ->assertOk()
        ->assertInertia(function ($page) {
            $catalogKeys = collect($page->toArray()['props']['agents'])->pluck('catalog_key')->filter();
            $groupKeys = collect($page->toArray()['props']['agentCatalogModules'])->pluck('key');

            expect($catalogKeys)->toContain('venda-sem-faturamento', 'locacao-fim')
                ->not->toContain('cobrador', 'chamados-sem-responsavel')
                ->and($groupKeys)->toContain('comercial', 'cadastros')
                ->not->toContain('financeiro', 'atendimento');

            return $page;
        });
});

it('não instala cargos de catálogo de módulos não contratados', function () {
    restrictCompanyModules(['sales']);
    Agent::query()->whereNotNull('catalog_key')->get()->each->forceDelete();

    app(AgentCatalogInstaller::class)->installMissing();

    expect(Agent::query()->where('catalog_key', 'venda-sem-faturamento')->exists())->toBeTrue()
        ->and(Agent::query()->where('catalog_key', 'cobrador')->exists())->toBeFalse();
});

it('oferece gatilhos só dos módulos contratados, mantendo o catálogo completo para validação', function () {
    restrictCompanyModules(['sales']);

    $offered = collect(AutomationTriggerEventCatalog::groupsForCompany())->flatMap(fn (array $group) => collect($group['events'])->pluck('value'));

    expect($offered)->toContain('sale.created', 'partner.created')
        ->not->toContain('rental.created', 'ticket.created', 'commercial.rental.approved', 'fiscal.document.rejected')
        ->and(AutomationTriggerEventCatalog::validKeys())->toContain('rental.created');
});

it('mostra no hub de relatórios só os hubs dos módulos contratados', function () {
    restrictCompanyModules(['sales']);

    expect(ReportCatalog::hubKeysForCompany())->toContain('cadastros', 'vendas', 'estoque', 'logs')
        ->not->toContain('financeiro', 'contratos', 'os', 'campo', 'fiscal', 'atendimentos');
});

it('não oferece ao copilot agentes de tela de módulos não contratados', function () {
    restrictCompanyModules(['rentals']);
    $registry = app(ScreenAgentRegistry::class);
    $keys = collect($registry->catalog())->pluck('key');

    expect($keys)->toContain('partners', 'contract-templates')
        ->not->toContain('pdv-registers', 'financial-titles-receivable', 'tax-groups')
        ->and(fn () => $registry->getForCompany('pdv-registers'))->toThrow(InvalidArgumentException::class);
});

it('oculta permissões e notificações de módulos não contratados na tela de perfis', function () {
    restrictCompanyModules(['sales']);

    $events = CompanyModulePermissions::visibleNotificationEvents(PermissionCatalog::notificationEvents());
    $resourcePrefixes = collect(CompanyModulePermissions::visiblePermissionModules())
        ->flatMap(fn (array $module) => collect($module['resources'])->pluck('permissionPrefix'));

    expect(CompanyModulePermissions::permissionVisible('commercial.rentals.view'))->toBeFalse()
        ->and(CompanyModulePermissions::permissionVisible('partners.clients.view'))->toBeTrue()
        ->and($events)->toHaveKey('commercial.sale.approved')
        ->not->toHaveKey('commercial.rental.approved')
        ->and($resourcePrefixes)->toContain('commercial.sales')
        ->not->toContain('commercial.rentals', 'tickets');
});
