<?php

use App\Construtor\Tools\InspectApiEndpointTool;
use App\Construtor\Tools\SampleApiEndpointTool;
use App\Construtor\Tools\SearchApiCatalogTool;
use App\Models\CashFlowEntry;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('SearchApiCatalogTool encontra cash-flow por palavra-chave', function () {
    $tool = app(SearchApiCatalogTool::class);

    $payload = json_decode((string) $tool->handle(new Request(['q' => 'cash-flow'])), true);

    expect($payload['count'])->toBeGreaterThan(0);
    expect(collect($payload['endpoints'])->pluck('path')->implode(' '))
        ->toContain('/api/v1/cash-flow');
});

it('InspectApiEndpointTool detalha endpoint do catálogo', function () {
    $tool = app(InspectApiEndpointTool::class);

    $payload = json_decode((string) $tool->handle(new Request([
        'method' => 'GET',
        'path' => '/api/v1/cash-flow',
    ])), true);

    expect($payload)->toHaveKey('endpoint');
    expect($payload['endpoint']['path'])->toContain('cash-flow');
});

it('SampleApiEndpointTool devolve shape real com date_fields sem hardcode', function () {
    CashFlowEntry::query()->create([
        'type' => 'in',
        'amount' => '150.50',
        'entry_date' => now()->toDateString(),
        'description' => 'Amostra construtor',
    ]);

    $tool = app(SampleApiEndpointTool::class);

    $payload = json_decode((string) $tool->handle(new Request([
        'method' => 'GET',
        'path' => '/api/v1/cash-flow',
        'query' => [
            'from' => now()->subMonth()->toDateString(),
            'to' => now()->toDateString(),
        ],
    ])), true);

    expect($payload['status'])->toBe(200);
    expect($payload['row_count_sampled'])->toBeGreaterThan(0);
    expect($payload['date_fields'])->toContain('entry_date');
    expect($payload['fields'])->toHaveKey('amount');
    expect($payload['fields'])->not->toHaveKey('date');
});
