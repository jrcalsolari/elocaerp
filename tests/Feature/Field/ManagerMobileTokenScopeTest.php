<?php

use App\Models\Sanctum\PersonalAccessToken;
use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

function initializeDemoTenancyForApi(): void
{
    $tenant = Tenant::query()->find('demo');

    if (! $tenant) {
        test()->seed(DatabaseSeeder::class);
        $tenant = Tenant::query()->find('demo');
    }

    if (! $tenant) {
        throw new RuntimeException('Tenant demo não encontrado.');
    }

    if (! tenancy()->initialized) {
        tenancy()->initialize($tenant);
    }

    setPermissionsTeamId($tenant->getKey());
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function issueFieldMobileTokenViaApi(string $app = 'technician'): string
{
    $response = test()->postJson(route('api.auth.token.store'), [
        'email' => 'admin@gestaohub.test',
        'password' => 'password',
        'device_name' => 'pest-mobile',
    ], [
        'X-LocERP-Field-App' => $app,
    ]);

    $response->assertCreated();

    return (string) $response->json('access_token');
}

test('auth token with manager header emits manager-mobile ability', function () {
    initializeDemoTenancyForApi();

    $managerToken = issueFieldMobileTokenViaApi('manager');
    $parsed = PersonalAccessToken::findToken($managerToken);

    expect($parsed)->not->toBeNull();
    expect($parsed->can('manager-mobile'))->toBeTrue();
    expect($parsed->can('field-mobile'))->toBeFalse();

    $fieldToken = issueFieldMobileTokenViaApi('technician');
    $fieldParsed = PersonalAccessToken::findToken($fieldToken);

    expect($fieldParsed?->can('field-mobile'))->toBeTrue();
    expect($fieldParsed?->can('manager-mobile'))->toBeFalse();
});
