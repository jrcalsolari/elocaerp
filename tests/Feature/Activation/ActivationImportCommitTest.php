<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\Branch;
use App\Models\ProductSupplier;
use App\Models\StockMovement;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationImportCommitService;
use App\Services\Activation\ActivationProjectService;
use App\Services\Activation\ActivationProposalDecisionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('commit de importação não cria movimentações de estoque', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $beforeMovements = StockMovement::query()->count();

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Commit'], auth()->id());

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('gedore.xml', $xml),
        );

        $decisions = app(ActivationProposalDecisionService::class);

        $project->proposals()
            ->where('status', ActivationProposalStatus::Pending)
            ->whereIn('kind', [
                ActivationProposalKind::Branch,
                ActivationProposalKind::Warehouse,
                ActivationProposalKind::Partner,
                ActivationProposalKind::Product,
            ])
            ->each(fn ($proposal) => $decisions->accept($proposal));

        expect(
            $project->files()->where('state', ActivationFileState::Staged)->count(),
        )->toBeGreaterThan(0);

        app(ActivationImportCommitService::class)->commit($project->fresh());

        expect(StockMovement::query()->count())->toBe($beforeMovements)
            ->and($project->fresh()->import_committed_at)->not->toBeNull();
    });
});

test('propostas aceitas de payment_method são gravadas no commit', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create(['name' => 'Pagamento']);

        $proposal = $project->proposals()->create([
            'kind' => ActivationProposalKind::PaymentMethod,
            'status' => ActivationProposalStatus::Pending,
            'decision' => ActivationProposalDecision::Accepted,
            'review_state' => 'ready',
            'match_status' => 'new',
            'natural_key' => 'payment_method:t_pag:17',
            'payload' => [
                't_pag' => '17',
                'name' => 'PIX implantacao',
            ],
        ]);

        app(ActivationImportCommitService::class)->commit($project->fresh());

        $proposal->refresh();

        expect($proposal->status->value)->toBe('approved')
            ->and($proposal->subject_id)->not->toBeNull();
    });
});

test('vínculo produto × fornecedor da nota de compra é gravado com o produto e o fornecedor criados no commit', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Vínculos'], auth()->id());

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('gedore.xml', $xml),
        );

        $decisions = app(ActivationProposalDecisionService::class);

        $project->proposals()
            ->where('status', ActivationProposalStatus::Pending)
            ->whereIn('kind', [
                ActivationProposalKind::Branch,
                ActivationProposalKind::Warehouse,
                ActivationProposalKind::Partner,
                ActivationProposalKind::Product,
                ActivationProposalKind::ProductSupplier,
            ])
            ->each(fn ($proposal) => $decisions->accept($proposal));

        $links = $project->proposals()->where('kind', ActivationProposalKind::ProductSupplier)->count();

        app(ActivationImportCommitService::class)->commit($project->fresh());

        expect($links)->toBeGreaterThan(0)
            ->and(ProductSupplier::query()->count())->toBe($links)
            ->and($project->proposals()->where('kind', ActivationProposalKind::ProductSupplier)->where('status', ActivationProposalStatus::Approved)->count())->toBe($links);
    });
});

test('vínculo produto × fornecedor cujo emitente é a própria empresa é descartado sem falhar a importação', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '50355890000122'],
            ['name' => 'Matriz', 'document' => '50355890000122', 'active' => true, 'is_main' => true],
        );

        $project = ActivationProject::query()->create(['name' => 'Venda própria']);

        $proposal = $project->proposals()->create([
            'kind' => ActivationProposalKind::ProductSupplier,
            'status' => ActivationProposalStatus::Pending,
            'decision' => ActivationProposalDecision::Accepted,
            'review_state' => 'ready',
            'match_status' => 'new',
            'natural_key' => 'product_supplier:50355890000122:10007',
            'payload' => [
                'supplier_document' => '50355890000122',
                'supplier_sku' => '10007',
                'gtin' => 'SEM GTIN',
                'product_description' => 'PISO PORCELANATO',
                'product_id' => null,
                'partner_id' => null,
            ],
        ]);

        app(ActivationImportCommitService::class)->commit($project->fresh());

        expect($proposal->fresh()->status)->toBe(ActivationProposalStatus::Rejected)
            ->and($project->fresh()->import_committed_at)->not->toBeNull();
    });
});
