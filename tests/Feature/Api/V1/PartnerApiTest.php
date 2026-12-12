<?php

use App\Models\Partner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('api v1 lead rejeita document na criação', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $response = $this->postJson('/api/v1/partners/leads', [
        'type' => 'pf',
        'name' => 'Lead Teste API',
        'document' => '12345678901',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['document']);
});

test('api v1 client pode ser criado com document', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $response = $this->postJson('/api/v1/partners/clients', [
        'type' => 'pf',
        'name' => 'Cliente API',
        'document' => '52998224725',
        'email' => 'cliente-api@test.com',
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.is_client', true);
    $response->assertJsonPath('data.name', 'Cliente API');
    $response->assertJsonPath('data.type_label', 'Pessoa física');
    $response->assertJsonPath('data.status_label', 'Ativo');
});

test('api v1 client show retorna 404 para parceiro sem papel client', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $lead = withTenant(fn () => Partner::query()->create([
        'type' => 'pf',
        'name' => 'Somente Lead',
        'is_lead' => true,
        'is_client' => false,
    ]));

    $response = $this->getJson("/api/v1/partners/clients/{$lead->id}");

    $response->assertNotFound();
});

test('api v1 partner lookups retornam origens e classificações', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $this->getJson('/api/v1/partner-origins')
        ->assertOk()
        ->assertJsonStructure(['data']);

    $this->getJson('/api/v1/partner-classifications')
        ->assertOk()
        ->assertJsonStructure(['data']);
});
