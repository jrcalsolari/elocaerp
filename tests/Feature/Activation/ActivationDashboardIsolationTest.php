<?php

use App\Enums\RecordOrigin;
use App\Models\FiscalDocument;
use App\Services\Fiscal\FiscalDocumentDashboard;
use App\Support\Activation\ActivationOperationalScope;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('painel fiscal ignora documentos de origem activation_import', function () {
    withTenant(function () {
        $dashboard = app(FiscalDocumentDashboard::class);
        $before = (float) collect($dashboard->overview()['kpis'])->firstWhere('key', 'value')['value'];

        FiscalDocument::query()->create([
            'type' => 'nf_purchase',
            'status' => 'imported',
            'record_origin' => RecordOrigin::ActivationImport,
            'total' => 5000,
            'subtotal' => 5000,
            'tax_total' => 0,
            'gross_amount' => 5000,
            'net_amount' => 5000,
        ]);

        $afterActivationOnly = (float) collect($dashboard->overview()['kpis'])->firstWhere('key', 'value')['value'];
        expect($afterActivationOnly)->toBe($before);

        FiscalDocument::query()->create([
            'type' => 'nfe',
            'status' => 'authorized',
            'total' => 100,
            'subtotal' => 100,
            'tax_total' => 0,
            'gross_amount' => 100,
            'net_amount' => 100,
        ]);

        $afterOperational = (float) collect($dashboard->overview()['kpis'])->firstWhere('key', 'value')['value'];
        expect($afterOperational - $before)->toBe(100.0);
    });
});

test('listagem fiscal esconde importados até a busca pedir', function () {
    actingAsTenantUser();

    FiscalDocument::query()->create([
        'type' => 'nfe',
        'status' => 'imported',
        'number' => 'QA-IMP-FISCAL',
        'record_origin' => RecordOrigin::ActivationImport,
        'total' => 10,
        'subtotal' => 10,
        'tax_total' => 0,
        'gross_amount' => 10,
        'net_amount' => 10,
    ]);

    $scoped = ActivationOperationalScope::fiscalDocuments()->count();

    $this->get(route('fiscal.documents.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('valueSummary.count', $scoped)
            ->where('items.data', fn ($rows) => collect($rows)->pluck('number')->doesntContain('QA-IMP-FISCAL'))
        );

    $this->get(route('fiscal.documents.index', ['search' => 'QA-IMP-FISCAL']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('items.data', fn ($rows) => collect($rows)->pluck('number')->contains('QA-IMP-FISCAL'))
        );
});
