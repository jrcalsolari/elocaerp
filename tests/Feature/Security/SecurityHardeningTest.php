<?php

use App\Models\Branch;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Policies\TicketPolicy;
use App\Services\Organization\TenantSettingService;
use App\Services\ProductLabels\ProductLabelImageLoader;
use App\Support\Broadcast\TenantBroadcastAuthorization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use League\OAuth2\Server\ResourceServer;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

/**
 * @param  list<string>  $permissions
 */
function actingAsLimitedTenantUser(array $permissions): User
{
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());

    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant->users()->syncWithoutDetaching([$user->id]);

    $role = Role::create(['name' => 'limited_'.Str::random(8), 'guard_name' => 'web', 'is_system' => false]);
    $role->syncPermissions($permissions);
    $user->assignRole($role);

    test()->actingAs($user);

    return $user;
}

function actingAsTenantOperator(): User
{
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());

    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant->users()->syncWithoutDetaching([$user->id]);
    $user->syncRoles([Role::findByName('operator', 'web')]);

    test()->actingAs($user);

    return $user;
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('usuário sem membership no tenant não acessa api partners', function () {
    $user = User::factory()->create([
        'email' => 'outsider@security.test',
        'password' => bcrypt('secret-password'),
        'email_verified_at' => now(),
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/partners');

    $response->assertForbidden();
});

test('token api exige membership no tenant alvo', function () {
    $user = User::factory()->create([
        'email' => 'no-tenant@security.test',
        'password' => bcrypt('secret-password'),
        'email_verified_at' => now(),
    ]);

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => 'no-tenant@security.test',
        'password' => 'secret-password',
        'device_name' => 'security-test',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email']);
});

test('operador não pode atribuir role admin na tela de usuários', function () {
    actingAsTenantOperator();

    $response = $this->post(route('settings.users.store'), [
        'name' => 'Novo Admin',
        'email' => 'novo-admin@security.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'roles' => ['admin'],
    ]);

    $response->assertForbidden();
});

test('broadcast compara uuid como string e recusa outro usuário', function () {
    $userA = User::factory()->create(['email_verified_at' => now()]);
    $userB = User::factory()->create(['email_verified_at' => now()]);

    expect(TenantBroadcastAuthorization::sameUser($userA, $userB->id))->toBeFalse();
    expect(TenantBroadcastAuthorization::sameUser($userA, $userA->id))->toBeTrue();
});

test('product label loader rejeita path absoluto', function () {
    actingAsTenantUser();

    $loader = app(ProductLabelImageLoader::class);

    expect($loader->load('/etc/passwd'))->toBe('');
    expect($loader->load('file:///etc/passwd'))->toBe('');
});

test('api financial title não aceita status direto no update', function () {
    $user = actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Título teste segurança',
        'amount' => 100,
        'due_date' => now()->addDays(7)->toDateString(),
        'status' => 'open',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $originalAmount = $title->amount;

    $response = $this->withToken($token)->patchJson("/api/v1/financial-titles/{$title->id}", [
        'status' => 'paid',
        'amount' => 9999,
    ]);

    $response->assertOk();

    $title->refresh();

    expect($title->status->value ?? $title->status)->not->toBe('paid');
    expect((float) $title->amount)->toBe((float) $originalAmount);
});

test('operador sem partners.delete recebe 403 ao excluir parceiro', function () {
    actingAsTenantOperator();

    $partner = Partner::query()->create([
        'name' => 'Parceiro Segurança',
        'type' => 'pj',
        'document' => '99887766000155',
        'is_client' => true,
    ]);

    $response = $this->from(route('partners.clients.index'))
        ->delete(route('partners.clients.destroy', $partner));

    $response->assertForbidden();
});

test('importação de cadastros exige permissão platform.import_export.create', function () {
    actingAsTenantOperator();

    $response = $this->get(route('imports.template', 'partners.clients'));

    $response->assertForbidden();
});

test('gate viewApiDocs nega usuário comum fora de local', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(Gate::allows('viewApiDocs'))->toBeFalse();

    $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);

    expect(Gate::forUser($user)->allows('viewApiDocs'))->toBeFalse();

    $master = User::factory()->create(['email_verified_at' => now(), 'is_master' => true]);

    expect(Gate::forUser($master)->allows('viewApiDocs'))->toBeTrue();
});

test('ticket policy exige permissão tickets.view', function () {
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());

    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant->users()->syncWithoutDetaching([$user->id]);

    $policy = app(TicketPolicy::class);

    expect($policy->viewAny($user))->toBeFalse();

    $user->assignRole(Role::findByName('operator', 'web'));

    expect($policy->viewAny($user))->toBeTrue();
});

test('api de usuarios nao acessa usuario fora do tenant atual', function () {
    actingAsLimitedTenantUser(['settings.users.update']);

    $outsider = User::factory()->create(['email_verified_at' => now()]);

    $this->getJson("/api/v1/users/{$outsider->id}")->assertNotFound();
    $this->putJson("/api/v1/users/{$outsider->id}", ['name' => 'Invasor'])->assertNotFound();

    expect($outsider->fresh()->name)->not->toBe('Invasor');
});

test('api de usuarios nao permite alterar usuario master', function () {
    actingAsLimitedTenantUser(['settings.users.update']);

    $master = User::factory()->create(['email_verified_at' => now(), 'is_master' => true]);
    $originalEmail = $master->email;

    $this->putJson("/api/v1/users/{$master->id}", ['email' => 'invasor@evil.test'])->assertForbidden();

    expect($master->fresh()->email)->toBe($originalEmail);
});

test('tela de usuarios nao permite alterar usuario master', function () {
    actingAsLimitedTenantUser(['settings.users.update']);

    $master = User::factory()->create(['email_verified_at' => now(), 'is_master' => true]);
    $originalEmail = $master->email;

    $this->put(route('settings.users.update', $master), ['email' => 'invasor@evil.test'])->assertForbidden();

    expect($master->fresh()->email)->toBe($originalEmail);
});

test('role custom nao pode ser criada com permissao que o criador nao possui', function () {
    actingAsLimitedTenantUser(['settings.roles.create', 'settings.roles.update']);

    $this->post(route('settings.roles.store'), [
        'name' => 'backdoor',
        'label' => 'Backdoor',
        'permissions' => ['settings.roles.create', 'financial.titles.view', 'settings.users.delete'],
    ])->assertSessionHasNoErrors();

    $role = Role::query()->where('name', 'backdoor')->first();

    expect($role)->not->toBeNull()
        ->and($role->permissions->pluck('name')->all())->toBe(['settings.roles.create']);
});

test('usuario nao pode auto-atribuir role pre-existente com permissao que nao possui', function () {
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());

    $overPrivileged = Role::create(['name' => 'over_privileged', 'guard_name' => 'web', 'is_system' => false]);
    $overPrivileged->syncPermissions(['financial.titles.view', 'settings.users.update']);

    $actor = actingAsLimitedTenantUser(['settings.users.update']);

    $branch = Branch::query()->where('active', true)->first();
    $warehouse = Warehouse::query()->where('branch_id', $branch->id)->first();

    $this->put(route('settings.users.update', $actor), [
        'role' => 'over_privileged',
        'location_access' => 'restricted',
        'branch_ids' => [(string) $branch->id],
        'warehouse_ids' => [(string) $warehouse->id],
    ])->assertForbidden();

    expect($actor->fresh()->hasRole('over_privileged'))->toBeFalse();
});

test('mfa pendente bloqueia chamadas de api mesmo com sessao web autenticada', function () {
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    app(TenantSettingService::class)->syncMfaMethods(['email']);

    $user = User::factory()->create(['email_verified_at' => now(), 'mfa_method' => 'email']);
    $tenant->users()->syncWithoutDetaching([$user->id]);

    $this->actingAs($user);

    $this->withHeader('Referer', 'http://localhost')
        ->getJson('/api/v1/auth/me')
        ->assertForbidden();
});

test('token de api nao e emitido para usuario totp sem codigo valido', function () {
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    app(TenantSettingService::class)->syncMfaMethods(['totp']);

    $secret = (new Google2FA)->generateSecretKey();

    $user = User::factory()->create([
        'email' => 'totp-token@test.com',
        'password' => bcrypt('secret-password'),
        'email_verified_at' => now(),
        'mfa_method' => 'totp',
    ]);
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $tenant->users()->syncWithoutDetaching([$user->id]);
    tenancy()->end();

    $this->postJson('/api/v1/auth/token', [
        'email' => 'totp-token@test.com',
        'password' => 'secret-password',
        'device_name' => 'cli-test',
    ])->assertUnprocessable();

    $validCode = (new Google2FA)->getCurrentOtp($secret);

    $this->postJson('/api/v1/auth/token', [
        'email' => 'totp-token@test.com',
        'password' => 'secret-password',
        'device_name' => 'cli-test',
        'mfa_code' => $validCode,
    ])->assertCreated();
});
