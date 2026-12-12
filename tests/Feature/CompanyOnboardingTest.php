<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Organization\TenantSettingService;
use App\Support\Onboarding\CompanyModuleCatalog;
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

test('tenant demo não restringe menu sem chave de módulos', function () {
    withTenant(function () {
        $service = app(CompanyOnboardingService::class);

        expect($service->isMenuRestricted())->toBeFalse()
            ->and($service->enabledModules())->toBeNull()
            ->and(CompanyModuleCatalog::isRouteAllowed('commercial.rentals.index', null))->toBeTrue();
    });
});

test('onboarding grava filial módulos e depósito no tenant', function () {
    actingAsTenantUser();

    $tenant = Tenant::query()->findOrFail('demo');

    withTenant(function () use ($tenant) {
        Branch::query()->forceDelete();
        Warehouse::query()->forceDelete();

        app(CompanyOnboardingService::class)->initializePendingTenant();

        app(CompanyOnboardingService::class)->createMainBranch([
            'name' => 'Filial onboarding',
            'trade_name' => 'Onboarding',
            'document' => '33444555000166',
            'business_regime' => 'lucro_presumido',
            'state_registration_exempt' => true,
            'address' => [
                'zip_code' => '01001000',
                'street' => 'Rua Teste',
                'number' => '10',
                'city' => 'São Paulo',
                'state' => 'SP',
            ],
        ], $tenant);

        app(CompanyOnboardingService::class)->syncModules(['sales', 'nfe']);
        app(CompanyOnboardingService::class)->createPrimaryWarehouse('Depósito onboarding');
        app(CompanyOnboardingService::class)->completeOnboarding();

        $enabled = app(CompanyOnboardingService::class)->enabledModules();

        expect($enabled)->toContain('sales', 'nfe', 'stock')
            ->and(CompanyModuleCatalog::isRouteAllowed('commercial.rentals.index', $enabled))->toBeFalse()
            ->and(CompanyModuleCatalog::isRouteAllowed('operation.sales.index', $enabled))->toBeTrue()
            ->and(Warehouse::query()->where('name', 'Depósito onboarding')->exists())->toBeTrue()
            ->and(app(TenantSettingService::class)->get(CompanyModuleCatalog::ONBOARDING_STATUS))
            ->toBe(CompanyModuleCatalog::STATUS_COMPLETED);
    });
});
