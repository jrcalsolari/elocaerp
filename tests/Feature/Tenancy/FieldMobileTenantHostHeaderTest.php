<?php

use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('header X-LocERP-Tenant-Host inicializa tenant em host central', function () {
    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'localhost'])
        ->withHeaders(['X-LocERP-Tenant-Host' => 'demo.localhost'])
        ->postJson('/api/v1/auth/token', [
            'email' => 'admin@gestaohub.test',
            'password' => 'password',
            'device_name' => 'pest-web',
        ]);

    $response->assertCreated()->assertJsonStructure(['access_token']);
});
