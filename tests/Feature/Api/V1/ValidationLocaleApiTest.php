<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('api v1 retorna erros de validação em português', function () {
    $user = actingAsTenantUser();
    $token = $user->createSanctumToken('validation-locale-test', ['*']);

    $response = $this->withToken($token->plainTextToken)->postJson('/api/v1/partners/clients', [
        'type' => 'pf',
        'name' => 'Cliente sem documento',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['document']);

    expect($response->json('errors.document.0'))
        ->not->toContain('The document field')
        ->toContain('CPF ou CNPJ');
});
