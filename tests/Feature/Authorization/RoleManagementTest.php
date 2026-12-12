<?php

use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;

uses()->group('authorization');

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('lista perfis do tenant', function () {
    actingAsTenantUser();

    $this->get(route('settings.roles.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Roles/Index')
            ->has('roles', 1)
            ->where('roles.0.name', 'operator'));
});

it('não lista super nem administrador na gestão de perfis', function () {
    $user = User::factory()->create(['is_master' => false]);
    $user->tenants()->attach('demo');

    actingAsTenantUser($user);

    $this->get(route('settings.roles.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('roles', 1)
            ->where('roles', fn ($roles) => collect($roles)->pluck('name')->intersect(['super', 'admin'])->isEmpty()));
});

it('cria perfil com permissões e notificações', function () {
    actingAsTenantUser();

    $user = auth()->user();
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions([
        'settings.roles.view',
        'settings.roles.create',
        'settings.roles.update',
    ]);

    $response = $this->post(route('settings.roles.store'), [
        'name' => 'Vendedor Teste',
        'label' => 'Vendedor',
        'permissions' => ['commercial.sales.view', 'commercial.sales.create'],
        'notification_events' => ['commercial.sale.approved'],
    ]);

    $response->assertRedirect();

    $role = Role::query()->where('name', 'vendedor_teste')->first();

    expect($role)->not->toBeNull()
        ->and($role->permissions->pluck('name')->all())->toContain('commercial.sales.view')
        ->and($role->notificationSubscriptions->pluck('event_key')->all())->toContain('commercial.sale.approved');
});

it('perfil administrador acessa tudo sem permissões sincronizadas no perfil', function () {
    $user = User::factory()->create(['is_master' => false]);
    $user->tenants()->attach(tenant('id'));

    actingAsTenantUser($user);

    $user->syncRoles(['admin']);

    $this->get(route('settings.roles.index'))->assertOk();
});

it('bloqueia rota sem permissão via middleware', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);

    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['partners.leads.view']);

    $this->get(route('settings.roles.index'))->assertForbidden();
});

it('aplica permissão por papel de parceiro nas rotas', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);

    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['partners.leads.view']);

    $this->get(route('partners.leads.index'))->assertOk();
    $this->get(route('partners.clients.index'))->assertForbidden();
});

it('operador demo acessa visitas de campo após TenantRolesSeeder', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);

    $this->get(route('field.visits.index'))->assertOk();
    $this->get(route('partners.employees.index'))->assertOk();
    $this->get(route('field.technicians.index'))->assertRedirect(route('partners.employees.index'));

    // Gestão de campo (templates de formulário, despacho) fica fora do perfil Operador.
    $this->get(route('field.form-templates.index'))->assertForbidden();
    $this->get(route('field.dispatch.map'))->assertForbidden();
});

it('não expõe permissões legadas na matriz de perfis', function () {
    actingAsTenantUser();

    $this->get(route('settings.roles.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('permissionModules')
            ->where('permissionModules', function ($modules) {
                $json = json_encode($modules);

                return ! str_contains($json, 'legado')
                    && ! str_contains($json, 'partners.legacy')
                    && ! str_contains($json, 'commercial.documents');
            }));
});
