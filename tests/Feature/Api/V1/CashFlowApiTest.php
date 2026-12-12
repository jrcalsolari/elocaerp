<?php

use App\Models\CashFlowEntry;
use Database\Seeders\DatabaseSeeder;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('api v1 cash flow index orders and filters by entry_date', function () {
    $user = actingAsTenantUser();
    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    CashFlowEntry::query()->create([
        'type' => 'in',
        'amount' => 100,
        'entry_date' => '2026-11-10',
        'description' => 'Entrada fora do intervalo',
    ]);

    CashFlowEntry::query()->create([
        'type' => 'in',
        'amount' => 200,
        'entry_date' => '2026-11-20',
        'description' => 'Entrada no intervalo',
    ]);

    CashFlowEntry::query()->create([
        'type' => 'out',
        'amount' => 300,
        'entry_date' => '2026-11-25',
        'description' => 'Saída no intervalo e mais recente',
    ]);

    $response = $this->withToken($token)
        ->getJson('/api/v1/cash-flow?from=2026-11-15&to=2026-11-30');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.description', 'Saída no intervalo e mais recente')
        ->assertJsonPath('data.1.description', 'Entrada no intervalo');
});
