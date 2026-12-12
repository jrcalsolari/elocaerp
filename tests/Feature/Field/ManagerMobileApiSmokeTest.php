<?php

use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());
});

function managerMobileBearer(): string
{
    $response = test()->postJson(route('api.auth.token.store'), [
        'email' => 'admin@gestaohub.test',
        'password' => 'password',
        'device_name' => 'pest-manager-smoke',
    ], [
        'X-LocERP-Field-App' => 'manager',
    ]);

    $response->assertCreated();

    return (string) $response->json('access_token');
}

it('returns 200 for manager cockpit and list endpoints', function (string $path) {
    $token = managerMobileBearer();

    $this->withToken($token)
        ->getJson($path)
        ->assertOk();
})->with([
    '/api/v1/cockpit/metrics?tab=geral',
    '/api/v1/cockpit/metrics?tab=campo',
    '/api/v1/partners/clients?per_page=1',
    '/api/v1/commercial-documents?type=quotation&per_page=1',
    '/api/v1/financial-titles?type=receivable&per_page=1',
    '/api/v1/stock-balances?per_page=1',
    '/api/v1/field/mobile/lookups/branches',
]);

it('returns 403 for manager token on central user admin routes', function () {
    $token = managerMobileBearer();

    $this->withToken($token)
        ->getJson('/api/v1/users')
        ->assertForbidden();
});
