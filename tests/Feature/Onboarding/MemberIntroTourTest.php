<?php

declare(strict_types=1);

use App\Models\TenantMember;
use App\Models\User;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Organization\TenantSettingService;
use App\Support\Authorization\SystemRoles;
use App\Support\Onboarding\CompanyModuleCatalog;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\DemoTenantDatabase;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    if (DemoTenantDatabase::hasSeedSnapshot()) {
        DemoTenantDatabase::restoreSeedSnapshot();
    }
});

function newTenantAdmin(string $role = SystemRoles::ADMIN): User
{
    $user = User::factory()->create(['is_master' => false]);
    actingAsTenantUser($user);
    $user->syncRoles([$role]);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function sharedOnboarding(): array
{
    $props = test()->get(route('cockpit.index'))->assertOk()->viewData('page')['props'];

    return $props['onboarding'];
}

it('apresenta as três ferramentas ao administrador novo de uma empresa já configurada', function () {
    newTenantAdmin();

    $onboarding = sharedOnboarding();

    expect($onboarding['showWizard'])->toBeTrue()
        ->and($onboarding['memberIntro'])->toBeTrue()
        ->and($onboarding['step'])->toBe('promo')
        ->and($onboarding['promoIndex'])->toBe(0)
        ->and($onboarding['promoRoutes'])->toBe(CompanyOnboardingService::PROMO_TOUR_ROUTES);
});

it('avança as apresentações na ordem e encerra ao concluir a terceira', function () {
    $user = newTenantAdmin();
    [$first, $second, $third] = CompanyOnboardingService::PROMO_TOUR_ROUTES;

    $this->post(route('onboarding.promo.explore'), ['route' => $first])
        ->assertSessionHas('pending_product_tour', $first);

    $this->post(route('onboarding.promo.complete'), ['route' => $second])
        ->assertSessionHasErrors('route');

    $this->post(route('onboarding.promo.complete'), ['route' => $first])->assertRedirect();
    expect(sharedOnboarding()['promoIndex'])->toBe(1);

    $this->post(route('onboarding.promo.complete'), ['route' => $second])->assertRedirect();
    $this->post(route('onboarding.promo.complete'), ['route' => $third])
        ->assertSessionHas('success', 'Tudo pronto. Bom trabalho!');

    $member = TenantMember::query()->findOrFail($user->getKey());

    expect($member->intro_tour_completed_at)->not->toBeNull()
        ->and(sharedOnboarding()['showWizard'])->toBeFalse()
        ->and(sharedOnboarding()['memberIntro'])->toBeFalse();
});

it('não apresenta a quem já concluiu, a quem não é administrador nem ao master', function () {
    $done = newTenantAdmin();
    TenantMember::query()->whereKey($done->getKey())->update(['intro_tour_completed_at' => now()]);
    expect(sharedOnboarding()['showWizard'])->toBeFalse();

    newTenantAdmin(SystemRoles::OPERATOR);
    expect(sharedOnboarding()['memberIntro'])->toBeFalse();

    actingAsTenantUser();
    expect(sharedOnboarding()['memberIntro'])->toBeFalse();
});

it('marca como vista a apresentação de quem fez a configuração inicial da empresa', function () {
    $user = newTenantAdmin();
    $service = app(CompanyOnboardingService::class);
    $settings = app(TenantSettingService::class);

    $settings->set(CompanyModuleCatalog::ONBOARDING_STATUS, CompanyModuleCatalog::STATUS_PENDING);
    $settings->set(CompanyModuleCatalog::ONBOARDING_STEP, 'promo');
    $settings->set(CompanyModuleCatalog::ONBOARDING_PROMO_INDEX, count(CompanyOnboardingService::PROMO_TOUR_ROUTES) - 1);

    expect($service->needsMemberIntro($user))->toBeFalse()
        ->and($service->advancePromoFor($user))->toBeTrue()
        ->and(TenantMember::query()->findOrFail($user->getKey())->intro_tour_completed_at)->not->toBeNull()
        ->and($service->needsMemberIntro($user))->toBeFalse();
});
