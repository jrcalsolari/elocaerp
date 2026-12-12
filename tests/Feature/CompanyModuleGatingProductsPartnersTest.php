<?php

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Product\StoreProductRequest;
use App\Models\TenantSetting;
use App\Services\Organization\TenantSettingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\RelatedRecords\RelatedRecordTabRegistry;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\DemoTenantDatabase;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    if (DemoTenantDatabase::hasSeedSnapshot()) {
        DemoTenantDatabase::restoreSeedSnapshot();
    }
});

/**
 * @param  list<string>|null  $modules
 */
function withCompanyModules(?array $modules, Closure $callback): void
{
    withTenant(function () use ($modules, $callback) {
        if ($modules === null) {
            TenantSetting::query()->where('key', CompanyModuleCatalog::COMPANY_MODULES)->delete();
        } else {
            app(TenantSettingService::class)->set(CompanyModuleCatalog::COMPANY_MODULES, $modules);
        }

        $callback();
    });
}

/**
 * @param  array<string, mixed>  $payload
 */
function preparedProductRequest(array $payload): StoreProductRequest
{
    $request = StoreProductRequest::create('/products', 'POST', $payload);
    (fn () => $this->prepareForValidation())->call($request);

    return $request;
}

test('abas relacionadas de produto e parceiro respeitam os módulos da empresa', function () {
    withCompanyModules(['sales'], function () {
        $productTabs = array_column(RelatedRecordTabRegistry::frontendTabsForProduct(), 'id');
        $clientTabs = RelatedRecordTabRegistry::tabIdsForPartnerRole(PartnerRoleKind::Client);

        expect($productTabs)->toContain('vendas', 'orcamentos', 'posicao')
            ->not->toContain('locacoes', 'envios', 'chamados', 'os', 'compras', 'notas')
            ->and($clientTabs)->toContain('vendas')
            ->not->toContain('locacoes', 'chamados', 'titulos', 'faturamento')
            ->and(RelatedRecordTabRegistry::isRelatedTab('clients', 'locacoes'))->toBeFalse()
            ->and(RelatedRecordTabRegistry::isRelatedTab('clients', 'vendas'))->toBeTrue()
            ->and(array_column(RelatedRecordTabRegistry::frontendTabsForPartnerRole(PartnerRoleKind::Supplier), 'id'))
            ->not->toContain('bens', 'compras');
    });
});

test('empresa sem restrição de módulos vê todas as abas relacionadas', function () {
    withCompanyModules(null, function () {
        expect(array_column(RelatedRecordTabRegistry::frontendTabsForProduct(), 'id'))
            ->toContain('locacoes', 'chamados', 'os', 'notas');
    });
});

test('novo produto de empresa que não loca nasce sem locação', function () {
    withCompanyModules(['sales'], function () {
        $request = preparedProductRequest(['name' => 'Produto venda']);

        expect($request->input('rental_enabled'))->toBeFalse()
            ->and($request->input('sale_enabled'))->toBeTrue();
    });

    withCompanyModules(['rentals'], function () {
        $request = preparedProductRequest(['name' => 'Equipamento']);

        expect($request->has('rental_enabled'))->toBeFalse()
            ->and($request->input('sale_enabled'))->toBeFalse();
    });
});

test('venda sem módulo de nota não exige NCM e grupo tributário', function () {
    withCompanyModules(['sales'], function () {
        $request = preparedProductRequest(['name' => 'Produto', 'sale_enabled' => true]);

        expect((fn () => $this->merchandiseSaleRequiresFiscalData())->call($request))->toBeFalse();
    });

    withCompanyModules(['sales', 'nfe'], function () {
        $request = preparedProductRequest(['name' => 'Produto', 'sale_enabled' => true]);

        expect((fn () => $this->merchandiseSaleRequiresFiscalData())->call($request))->toBeTrue();
    });
});
