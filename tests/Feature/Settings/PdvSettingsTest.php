<?php

use App\Models\Branch;
use App\Models\TenantSetting;
use App\Services\Platform\PdvSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('configuracoes pdv ignoram o antigo modo global de NFC-e', function () {
    actingAsTenantUser();

    $this->put(route('settings.pdv-settings.update'), [
        'emit_nfce_mode' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(app(PdvSettingService::class)->all())->not->toHaveKey('emit_nfce_mode')
        ->and(TenantSetting::query()->where('key', 'pdv.emit_nfce_mode')->exists())->toBeFalse()
        ->and(Branch::query()->where('nfce_emission_enabled', true)->exists())->toBeFalse();
});

test('tela de configuracoes pdv mostra que a NFC-e e configurada por filial', function () {
    actingAsTenantUser();

    $this->get(route('settings.pdv-settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Pdv/Index')
            ->missing('settings.emit_nfce_mode')
            ->has('nfceBranches.0', fn ($branch) => $branch
                ->hasAll(['id', 'name'])
                ->where('nfce_emission_enabled', false)
            )
        );
});
