<?php

use App\Services\Platform\PdvSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('configuracoes pdv rejeitam emitir automaticamente stub', function () {
    actingAsTenantUser();

    $this->put(route('settings.pdv-settings.update'), [
        'emit_nfce_mode' => '2',
    ])->assertSessionHasErrors('emit_nfce_mode');
});

test('configuracoes pdv salvam modo desabilitado', function () {
    actingAsTenantUser();

    $this->put(route('settings.pdv-settings.update'), [
        'emit_nfce_mode' => '0',
    ])->assertRedirect()->assertSessionHas('success');

    expect(app(PdvSettingService::class)->all()['emit_nfce_mode'])->toBe('0');
});

test('tela de configuracoes pdv nao oferece stub v1', function () {
    actingAsTenantUser();

    $this->get(route('settings.pdv-settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Pdv/Index')
            ->where('settings.emit_nfce_mode', fn ($mode) => in_array((string) $mode, ['0', '1'], true))
        );
});
