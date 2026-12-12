<?php

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoTenantSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'plt011w']);
    $this->seed(DatabaseSeeder::class);
});

test('get edit do usuario master nao retorna 500', function () {
    $user = actingAsTenantUser();

    expect($user->isMaster())->toBeTrue();

    $this->withoutVite();
    $response = $this->get(route('settings.users.index', [
        '_modal' => 'edit',
        '_record' => $user->id,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Settings/Users/Index')
        ->where('modalProps.record.id', $user->id)
        ->where('modalProps.record.email', $user->email)
        ->where('modalProps.record.name', $user->name)
    );
});

test('usuario master pode ser atualizado nesta tela', function () {
    $user = actingAsTenantUser();

    $response = $this->put(route('settings.users.update', $user), [
        'name' => 'Admin Master Editado',
        'email' => $user->email,
        'role' => 'admin',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    expect($user->fresh()->name)->toBe('Admin Master Editado');
});

test('seeder demo cria operator e a listagem mostra 2 usuarios do tenant', function () {
    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $operator = User::query()->where('email', 'operador@gestaohub.test')->first();
    $tenant = Tenant::query()->find('demo');

    expect($admin)->not->toBeNull()
        ->and($admin->isMaster())->toBeTrue()
        ->and($operator)->not->toBeNull()
        ->and($operator->isMaster())->toBeFalse()
        ->and($operator->name)->toBe('Operador Gestão Hub');

    expect($tenant->users()->whereKey($operator->id)->exists())->toBeTrue();

    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());
    expect($operator->hasRole('operator'))->toBeTrue();
    tenancy()->end();

    actingAsTenantUser();

    $this->withoutVite();
    $response = $this->get(route('settings.users.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Settings/Users/Index')
        ->has('users.data', 2)
        ->where('users.data.0.email', 'admin@gestaohub.test')
        ->where('users.data.0.role_label', 'Super')
        ->where('users.data.1.email', 'operador@gestaohub.test')
        ->where('users.data.1.role_label', 'Operador')
    );
});

test('seeder do operator e idempotente e nao quebra o master', function () {
    $this->seed(DemoTenantSeeder::class);

    expect(User::query()->where('email', 'operador@gestaohub.test')->count())->toBe(1)
        ->and(User::query()->where('email', 'admin@gestaohub.test')->count())->toBe(1)
        ->and(User::query()->where('email', 'admin@gestaohub.test')->first()->isMaster())->toBeTrue();
});
