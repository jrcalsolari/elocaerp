<?php

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Services\Activation\ActivationDiagnosticAggregationOrchestrator;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('agregador de diagnóstico resume emissão e logística', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Agg',
            'status' => 'collecting',
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'nfe.xml',
            'storage_path' => 'activation/test/nfe.xml',
            'sha256' => hash('sha256', 'agg'),
            'byte_size' => 100,
            'state' => ActivationFileState::Staged,
            'normalized' => [
                'document' => [
                    'document_kind' => 'nfe',
                    'model' => '55',
                    'tp_nf' => '1',
                    'issue_date' => '2024-06-15',
                ],
                'participants' => [
                    'issuer' => [
                        'document' => '12345678000199',
                        'name' => 'Emitente',
                        'crt' => '1',
                        'address' => ['state' => 'SP'],
                    ],
                ],
                'totals' => [
                    'total' => '1000.00',
                    'freight_amount' => '50.00',
                    'insurance' => '10.00',
                    'discount' => '0.00',
                    'other' => '5.00',
                    'ipi' => '0.00',
                ],
                'transport' => [
                    'mod_frete' => '0',
                    'carrier' => ['document' => '98765432000111', 'name' => 'Transp'],
                ],
                'items' => [
                    [
                        'description' => 'Produto A',
                        'barcode' => '7891234567895',
                        'quantity' => '2',
                        'total' => '900.00',
                        'ncm' => '12345678',
                        'cfop' => '5102',
                    ],
                ],
                'payments' => [
                    'methods' => [
                        ['t_pag' => '01', 'v_pag' => '1000.00'],
                    ],
                ],
            ],
        ]);

        $result = app(ActivationDiagnosticAggregationOrchestrator::class)->run($project);

        expect($result['emission_dashboard']['note_count'])->toBe(1)
            ->and($result['emission_dashboard']['total_value'])->toBe('1000.00')
            ->and($result['logistics_analytics']['composition']['freight'])->toBe('50.00')
            ->and($result['company_profile']['branches'][0]['crt_observed'] ?? null)->toBe('1')
            ->and($result['item_analytics']['top']['products'][0]['label'] ?? null)->toBe('Produto A')
            ->and((string) ($result['item_analytics']['top']['products'][0]['key'] ?? ''))->toBe('gtin:7891234567895');
    });
});
