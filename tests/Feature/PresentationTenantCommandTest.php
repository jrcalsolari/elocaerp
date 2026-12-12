<?php

use App\Enums\TenantProvisionStatus;
use App\Models\CashFlowEntry;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Tenant;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Tenancy\TenantProvisioningService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    tenancy()->end();

    foreach (['apresentacao', 'implantacao'] as $tenantId) {
        if ($tenant = Tenant::query()->find($tenantId)) {
            app(TenantProvisioningService::class)->delete($tenant);
        }
    }
});

test('cria a empresa de implantação vazia, com todos os módulos e sem onboarding pendente', function () {
    $this->artisan('demo:presentation-tenant', ['--only' => 'implantacao', '--fresh' => true])
        ->assertSuccessful();

    $tenant = Tenant::query()->findOrFail('implantacao');

    expect($tenant->provision_status)->toBe(TenantProvisionStatus::Ready)
        ->and($tenant->document_digits)->toBe('50355890000122')
        ->and($tenant->domains()->value('domain'))->toBe('implantacao.localhost')
        ->and(Tenant::query()->find('apresentacao'))->toBeNull();

    tenancy()->initialize($tenant);

    $onboarding = app(CompanyOnboardingService::class);
    expect($onboarding->isOnboardingPending())->toBeFalse()
        ->and($onboarding->enabledModules())->toEqualCanonicalizing(
            CompanyModuleCatalog::expandEnabledModules(CompanyModuleCatalog::allModuleKeys())
        )
        ->and(Partner::query()->count())->toBe(0);
});

test('cria a empresa da apresentação com histórico financeiro de 13 meses e uma NF-e rejeitada', function () {
    $this->artisan('demo:presentation-tenant', ['--only' => 'apresentacao', '--fresh' => true])
        ->assertSuccessful();

    tenancy()->initialize(Tenant::query()->findOrFail('apresentacao'));

    $months = CashFlowEntry::query()
        ->where('entry_date', '>=', now()->subMonthsNoOverflow(12)->startOfMonth())
        ->pluck('entry_date')
        ->map(fn ($date) => $date->format('Y-m'))
        ->unique();

    $rejected = FiscalDocument::query()->where('status', 'rejected')->sole();

    expect(FinancialTitle::query()->where('notes', 'Histórico apresentação')->whereColumn('paid_amount', 'amount')->count())
        ->toBeGreaterThan(200)
        ->and($months)->toHaveCount(13)
        ->and($rejected->status_code)->toBe('232')
        ->and(CommercialDocument::query()->where('number', 'like', '%DEMO%')->exists())->toBeFalse()
        ->and(Partner::query()->find($rejected->partner_id)->state_registration)->toBeNull();
});

test('recusa empresa desconhecida em --only', function () {
    $this->artisan('demo:presentation-tenant', ['--only' => 'outra'])
        ->assertFailed();

    expect(Tenant::query()->whereIn('id', ['apresentacao', 'implantacao'])->exists())->toBeFalse();
});
