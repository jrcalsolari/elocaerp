<?php

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('api v1 auth token requer credenciais válidas', function () {
    $response = $this->postJson('/api/v1/auth/token', [
        'email' => 'invalid@example.com',
        'password' => 'wrong-password',
        'device_name' => 'test',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email']);
});

test('api v1 auth token emite bearer sanctum', function () {
    $user = User::factory()->create([
        'email' => 'api-token@test.com',
        'password' => bcrypt('secret-password'),
        'email_verified_at' => now(),
    ]);

    $tenant = Tenant::query()->find('demo');
    $tenant?->users()->syncWithoutDetaching([$user->id]);

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => 'api-token@test.com',
        'password' => 'secret-password',
        'device_name' => 'cli-test',
    ]);

    $response->assertCreated();
    $response->assertJsonStructure(['token_type', 'access_token']);
    expect($user->sanctumTokens()->count())->toBe(1);
});

test('api v1 partners requer autenticação', function () {
    $response = $this->getJson('/api/v1/partners');

    $response->assertUnauthorized();
});

test('api v1 partners retorna dados com sanctum token', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    $tenant?->users()->syncWithoutDetaching([$user->id]);
    setPermissionsTeamId($tenant->getKey());
    $user->assignRole(Role::findByName('admin', 'web'));

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/partners');

    $response->assertOk();
    $response->assertJsonStructure(['data']);
});

test('api v1 auth me retorna usuário autenticado', function () {
    $user = User::factory()->create([
        'email' => 'auth-me@test.com',
        'password' => bcrypt('secret-password'),
        'email_verified_at' => now(),
    ]);
    $tenant = Tenant::query()->find('demo');
    $tenant?->users()->syncWithoutDetaching([$user->id]);

    $tokenResponse = $this->postJson('/api/v1/auth/token', [
        'email' => 'auth-me@test.com',
        'password' => 'secret-password',
        'device_name' => 'test',
    ]);

    $tokenResponse->assertCreated();

    $response = $this->withToken($tokenResponse->json('access_token'))->getJson('/api/v1/auth/me');

    $response->assertOk();
    $response->assertJson([
        'email' => 'auth-me@test.com',
    ]);
});
