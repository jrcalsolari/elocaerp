<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('documentação da API não abre para visitante nem em ambiente local', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->get(route('scramble.docs.ui'))
        ->assertRedirect(route('login'));

    $this->get(route('scramble.docs.document'))
        ->assertRedirect(route('login'));
});

test('fora de local só o usuário master abre a documentação da API', function () {
    app()->detectEnvironment(fn () => 'production');

    actingAsTenantUser(User::factory()->create([
        'email_verified_at' => now(),
        'is_master' => false,
    ]));

    $this->get(route('scramble.docs.ui'))->assertForbidden();

    actingAsTenantUser(User::factory()->create([
        'email_verified_at' => now(),
        'is_master' => true,
    ]));

    $this->get(route('scramble.docs.ui'))->assertOk();
    $this->get(route('scramble.docs.document'))->assertOk();
});

test('menu da plataforma aponta a documentação da API para uma nova aba', function () {
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));

    expect($tabs)->toContain("route: 'scramble.docs.ui'")
        ->and($tabs)->toContain("label: 'Documentação da API'")
        ->and($tabs)->toContain('external: true')
        ->and($shell)->toContain('target="_blank"')
        ->and($shell)->toContain('rel="noopener noreferrer"');
});
