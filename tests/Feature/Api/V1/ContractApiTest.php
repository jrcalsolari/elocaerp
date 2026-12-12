<?php

use App\Models\CommercialDocument;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('api v1 contracts expõe o nome do cliente nas partes do contrato', function () {
    actingAsTenantUser();

    $contract = withTenant(function (): CommercialDocument {
        $partner = Partner::query()->create(['name' => 'Cliente da API de contratos', 'is_client' => true]);
        $contract = CommercialDocument::query()->create(['type' => 'rental', 'status' => 'draft', 'number' => 'API-CT-1']);
        $contract->parties()->create(['partner_id' => $partner->id, 'role' => 'client']);

        return $contract;
    });

    $this->getJson('/api/v1/contracts/'.$contract->id)
        ->assertOk()
        ->assertJsonPath('data.parties.0.role', 'client')
        ->assertJsonPath('data.parties.0.partner.name', 'Cliente da API de contratos');
});
