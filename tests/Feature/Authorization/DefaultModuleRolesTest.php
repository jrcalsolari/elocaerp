<?php

use App\Models\Role;
use App\Services\Authorization\DefaultModuleRolesService;
use App\Services\Organization\CompanyOnboardingService;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\DemoTenantDatabase;

uses()->group('authorization');

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    if (DemoTenantDatabase::hasSeedSnapshot()) {
        DemoTenantDatabase::restoreSeedSnapshot();
    }
});

it('cria perfis prontos apenas dos módulos escolhidos pela empresa', function () {
    withTenant(function () {
        app(CompanyOnboardingService::class)->syncModules(['sales', 'financial']);

        $names = Role::query()->pluck('name')->all();

        expect($names)->toContain('vendas', 'caixa_pdv', 'financeiro', 'estoque')
            ->not->toContain('locacoes', 'atendimento', 'gestor_campo', 'servicos');

        $sales = Role::query()->where('name', 'vendas')->firstOrFail();
        $salesPermissions = $sales->permissions->pluck('name')->all();

        expect($sales->label)->toBe('Vendas')
            ->and((bool) $sales->is_system)->toBeFalse()
            ->and($salesPermissions)->toContain('commercial.sales.create', 'products.view')
            ->not->toContain('products.update', 'financial.titles.view', 'commercial.rentals.view');
    });
});

it('não sobrescreve perfil que a empresa já ajustou', function () {
    withTenant(function () {
        app(DefaultModuleRolesService::class)->ensureForModules(['financial']);

        $role = Role::query()->where('name', 'financeiro')->firstOrFail();
        $role->syncPermissions(['financial.titles.view']);

        app(DefaultModuleRolesService::class)->ensureForModules(['financial', 'rentals']);

        expect($role->fresh()->permissions->pluck('name')->all())->toBe(['financial.titles.view'])
            ->and(Role::query()->where('name', 'locacoes')->exists())->toBeTrue();
    });
});

it('não cria perfis de módulo para empresa sem restrição de módulos', function () {
    withTenant(function () {
        expect(app(CompanyOnboardingService::class)->enabledModules())->toBeNull()
            ->and(Role::query()->where('name', 'vendas')->exists())->toBeFalse();
    });
});
