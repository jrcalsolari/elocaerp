<?php

use App\Models\TenantSetting;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('tenant demo sem timezone salvo continua UTC e não é atualizado automaticamente', function () {
    actingAsTenantUser();

    withTenant(function () {
        expect(TenantSetting::query()->where('key', TenantSettingService::TIMEZONE)->exists())->toBeFalse();
        expect(app(TenantSettingService::class)->timezone())->toBe('UTC');
    });

    $this->get(route('settings.general.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/General/Index')
            ->where('settings.timezone', 'UTC'));
});

test('salvar fuso horário persiste em tenant_settings', function () {
    actingAsTenantUser();

    $this->put(route('settings.general.update'), [
        'timezone' => 'America/Sao_Paulo',
    ])->assertRedirect();

    withTenant(function () {
        expect(app(TenantSettingService::class)->timezone())->toBe('America/Sao_Paulo');
    });

    $this->get(route('settings.general.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('settings.timezone', 'America/Sao_Paulo'));
});

test('atualizar apenas regras de locação não grava timezone', function () {
    actingAsTenantUser();

    $this->put(route('settings.general.update'), [
        'rental_asset_selection_enabled' => true,
        'rental_asset_selection_required' => false,
    ])->assertRedirect();

    withTenant(function () {
        expect(TenantSetting::query()->where('key', TenantSettingService::TIMEZONE)->exists())->toBeFalse();
        expect(app(TenantSettingService::class)->timezone())->toBe('UTC');
    });
});
