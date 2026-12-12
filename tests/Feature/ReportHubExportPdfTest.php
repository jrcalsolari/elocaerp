<?php

use App\Reports\ReportCatalog;
use App\Reports\Support\ReportColumnRegistry;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('export pdf rejeita mais colunas que o teto', function () {
    $definition = ReportCatalog::findOrFail('cadastros.clientes');
    $catalog = ReportColumnRegistry::columnsFor($definition);
    $keys = array_column($catalog, 'key');
    $max = (int) config('catalog_export.pdf_max_columns', 8);
    $selected = array_slice($keys, 0, $max + 1);

    $query = http_build_query([
        'format' => 'pdf',
        'columns' => $selected,
    ]);

    $response = $this->get(route('platform.report-hub.export', ['reportId' => 'cadastros.clientes']).'?'.$query);

    $response->assertStatus(422);
});

test('export pdf aceita até o teto de colunas', function () {
    $definition = ReportCatalog::findOrFail('cadastros.clientes');
    $catalog = ReportColumnRegistry::columnsFor($definition);
    $keys = array_column($catalog, 'key');
    $max = (int) config('catalog_export.pdf_max_columns', 8);
    $selected = array_slice($keys, 0, $max);

    $query = http_build_query([
        'format' => 'pdf',
        'columns' => $selected,
    ]);

    $response = $this->get(route('platform.report-hub.export', ['reportId' => 'cadastros.clientes']).'?'.$query);

    $response->assertOk();
});
