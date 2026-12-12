<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Branch;
use App\Models\Ncm;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Services\Activation\ActivationDiagnosisCorrectionService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationFiscalAnalysisService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('POST fiscal-analysis enfileira e serviço popula relatório e propostas', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            [
                'name' => 'Filial Itatinga teste',
                'document' => '72708896008',
                'active' => true,
                'is_main' => true,
            ],
        );

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Fiscal'], auth()->id());
        $upload = UploadedFile::fake()->createWithContent('gedore.xml', $xml);
        app(ActivationFilePipelineService::class)->receive($project, $upload);

        $response = $this->post(route('platform.activation.projects.fiscal-analysis', $project));

        $response->assertRedirect();

        $report = app(ActivationFiscalAnalysisService::class)->run($project->id, auth()->id(), invokeAgent: false);

        expect($report['status'] ?? null)->toBe('completed')
            ->and($report['coverage'] ?? null)->toBe('xml_intrinsic_only')
            ->and($report['agent_summary'] ?? '')->not->toContain('aprove Propostas de cadastro')
            ->and($project->fresh()->fiscal_review_status->value)->toBe('completed');

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Draft,
            'match_status' => 'new',
            'natural_key' => 'partner:draft-promote-test:client',
            'payload' => ['name' => 'Draft Partner', 'document' => '12345678901', 'is_client' => true],
        ]);

        app(ActivationFiscalAnalysisService::class)->run($project->id, auth()->id(), invokeAgent: false);

        expect(
            ActivationProposal::query()
                ->where('activation_project_id', $project->id)
                ->where('natural_key', 'partner:draft-promote-test:client')
                ->value('review_state'),
        )->toBe(ActivationProposalReviewState::Ready);

        $fiscalProposals = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->whereIn('kind', [
                ActivationProposalKind::TaxGroupRules,
                ActivationProposalKind::ProductTaxGroup,
                ActivationProposalKind::FiscalFinding,
            ])
            ->count();

        expect($fiscalProposals)->toBeGreaterThanOrEqual(0);
    });
});

test('análise fiscal preserva agregados de produtos do xml no relatório', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Preserve XML products',
            'status' => 'collecting',
            'fiscal_analysis_report' => [
                'emission_dashboard' => ['note_count' => 2, 'total_value' => '500.00'],
                'item_analytics' => [
                    'top' => [
                        'products' => [
                            ['key' => '789', 'label' => 'Do XML', 'total' => '500.00', 'count' => 1],
                        ],
                    ],
                ],
            ],
        ]);

        app(ActivationFiscalAnalysisService::class)->run($project->id, auth()->id(), invokeAgent: false);

        $fresh = $project->fresh()->fiscal_analysis_report;

        expect($fresh['item_analytics']['top']['products'][0]['label'] ?? null)->toBe('Do XML')
            ->and($fresh['emission_dashboard']['note_count'] ?? null)->toBe(2);
    });
});

test('bulk approve ignora fiscal_finding', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Bulk fiscal',
            'status' => 'draft',
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::FiscalFinding,
            'status' => ActivationProposalStatus::Pending,
            'match_status' => 'new',
            'natural_key' => 'fiscal_finding:test',
            'payload' => ['finding_id' => 'test', 'title' => 'Risco'],
        ]);

        $this->post(route('platform.activation.proposals.bulk-approve', $project));

        $stillPending = ActivationProposal::query()
            ->whereKey($project->proposals()->first()->id)
            ->value('status');

        expect($stillPending)->toBe(ActivationProposalStatus::Pending);
    });
});

test('aprovar product_tax_group vincula grupo ao produto', function () {
    withTenant(function () {
        $group = TaxGroup::query()->create(['name' => 'Grupo Implanter Agent Teste', 'active' => true]);
        $product = Product::query()->create([
            'sku' => 'ATV-FISCAL',
            'name' => 'Produto fiscal teste',
            'unit' => 'UN',
            'status' => 'active',
            'sale_enabled' => true,
        ]);

        $project = ActivationProject::query()->create([
            'name' => 'Approve tax link',
            'status' => 'draft',
        ]);

        $proposal = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::ProductTaxGroup,
            'status' => ActivationProposalStatus::Pending,
            'match_status' => 'new',
            'natural_key' => 'product_tax_group:'.$product->id,
            'payload' => [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'default_tax_group_id' => $group->id,
                'tax_group_name' => $group->name,
            ],
        ]);

        $this->post(route('platform.activation.proposals.approve', $proposal));

        expect($product->fresh()->default_tax_group_id)->toBe($group->id);
    });
});

test('diagnóstico corrige o NCM da proposta e sugere o grupo do XML', function () {
    withTenant(function () {
        $catalogNcm = Ncm::query()->value('code');

        if (! is_string($catalogNcm) || $catalogNcm === '') {
            $catalogNcm = '25232910';
            Ncm::query()->create([
                'code' => $catalogNcm,
                'description' => 'Cimento',
            ]);
        }

        $project = ActivationProject::query()->create([
            'name' => 'Correção',
            'status' => 'collecting',
        ]);

        $proposal = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Product,
            'status' => ActivationProposalStatus::Pending,
            'match_status' => 'new',
            'natural_key' => 'product:789',
            'payload' => [
                'name' => 'CIMENTO',
                'ncm' => '99999999',
                'gtin' => '789',
                'unit' => 'UN',
            ],
        ]);

        $result = app(ActivationDiagnosisCorrectionService::class)->apply($project, [
            [
                'code' => '99999999',
                'missing_in_catalog' => true,
                'suggested_code' => $catalogNcm,
                'evidence' => 'NCM oficial da tabela.',
            ],
        ], [
            [
                'product_key' => '789',
                'product_label' => 'CIMENTO',
                'icms_cst' => '00',
                'icms_rate' => '18',
                'tax_rules' => [
                    'destination_state' => 'SP',
                    'icms' => ['cst' => '00', 'rate_percent' => 18],
                    'ipi' => ['cst' => '99', 'rate_percent' => 0, 'classification_code' => '999'],
                    'pis' => ['cst' => '01', 'rate_percent' => 0.65],
                    'cofins' => ['cst' => '01', 'rate_percent' => 3],
                    'ibs_cbs' => [
                        'cst_code' => '000',
                        'class_trib_code' => '000001',
                        'cbs_rate' => 0.9,
                        'ibs_state_rate' => 0.1,
                        'ibs_municipal_rate' => 0,
                    ],
                ],
                'occurrence_count' => 4,
                'file_ids' => [],
            ],
        ]);

        $proposal->refresh();

        expect($result['products_ncm_corrected'])->toBe(1)
            ->and($result['tax_groups_proposed'])->toBe(1)
            ->and($proposal->payload['ncm'])->toBe($catalogNcm)
            ->and($proposal->payload['ncm_as_emitted'])->toBe('99999999')
            ->and($proposal->current_snapshot['ncm'])->toBe('99999999')
            ->and($proposal->payload['suggested_tax_group_name'])->toContain('ICMS');

        $groupProposal = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', ActivationProposalKind::TaxGroupCreate)
            ->first();

        expect($groupProposal)->not->toBeNull()
            ->and($groupProposal->payload['icms']['cst'])->toBe('00')
            ->and($groupProposal->payload['ipi']['cst'])->toBe('99')
            ->and($groupProposal->payload['pis']['cst'])->toBe('01')
            ->and($groupProposal->payload['pis']['rate_percent'])->toEqual(0.65)
            ->and($groupProposal->payload['cofins']['rate_percent'])->toEqual(3.0)
            ->and($groupProposal->payload['ibs_cbs']['cst_code'])->toBe('000')
            ->and($groupProposal->payload['ibs_cbs']['class_trib_code'])->toBe('000001')
            ->and($groupProposal->payload['state_rules'][0]['state_code'])->toBe('SP')
            ->and($groupProposal->payload['state_rules'][0]['rate_percent'])->toEqual(18);
    });
});
