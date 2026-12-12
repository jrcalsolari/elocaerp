<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('logística envia painel dos últimos 14 dias nas quatro listagens', function () {
    actingAsTenantUser();

    $routes = [
        'operation.commitments.index',
        'operation.shipments.index',
        'operation.rental-returns.index',
        'operation.inspections.index',
    ];

    foreach ($routes as $name) {
        $this->get(route($name))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('dashboard.kpis', 4)
                ->has('dashboard.charts', 2)
                ->has('dashboard.charts.1.categories', 14)
                ->has('dashboard.insights')
            );
    }
});
