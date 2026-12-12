<?php

use App\Models\Partner;
use App\Reports\ReportRunner;
use App\Reports\Support\ReportFilters;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('export usa per_page elevado e meta reflete total maior que preview', function () {
    $seededClients = Partner::query()->where('is_client', true)->count();
    expect($seededClients)->toBeGreaterThanOrEqual(3);

    $runner = app(ReportRunner::class);

    $previewFilters = ReportFilters::fromRequest(request()->merge(['per_page' => 2]));
    $preview = $runner->run('cadastros.clientes', $previewFilters);
    $previewArray = $preview->toArray();

    expect($previewArray['meta']['displayedRows'])->toBeLessThanOrEqual(2)
        ->and($previewArray['meta']['totalRows'])->toBe($seededClients);

    $exportFilters = ReportFilters::forExport(ReportFilters::fromRequest(request()));
    expect($exportFilters['per_page'])->toBe(ReportFilters::EXPORT_PER_PAGE);

    $exported = $runner->run('cadastros.clientes', $exportFilters);
    expect(count($exported->rows))->toBe($seededClients);
});

test('export pdf responde inline quando embed=1', function () {
    $response = $this->get(route('platform.report-hub.export', [
        'reportId' => 'cadastros.clientes',
        'format' => 'pdf',
        'embed' => '1',
    ]));

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('inline');
});
