<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Jobs\Activation\ActivationBulkApproveProposalsJob;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationProposalBulkTaskService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config([
        'activation.defer_erp_commit' => true,
        'activation.bulk_approve.chunk_size' => 5,
    ]);
});

test('bulk approve job enfileira próximo chunk enquanto restam propostas', function () {
    withTenant(function () {
        Queue::fake();

        $project = ActivationProject::query()->create([
            'name' => 'Chunk chain',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        for ($i = 0; $i < 12; $i++) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::Partner,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'partner:chunk:'.$i,
                'payload' => ['name' => 'P '.$i, 'document' => '12345678901', 'is_client' => true],
            ]);
        }

        app(ActivationProposalBulkTaskService::class)->start($project, 12, 'parceiros');
        $user = auth()->user();

        $job = new ActivationBulkApproveProposalsJob(tenant('id'), (string) $project->id, (string) $user->id, null);
        app()->call([$job, 'handle']);

        expect($project->fresh()->long_running_task['done'] ?? 0)->toBe(5)
            ->and(app(ActivationApprovalService::class)
                ->countBulkAcceptApprovable((string) $project->id, null))->toBe(7);

        Queue::assertPushed(ActivationBulkApproveProposalsJob::class);
    });
});

test('decisão individual é bloqueada enquanto aceite em massa roda', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Lock',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        $proposal = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Branch,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'branch:1',
            'payload' => ['name' => 'Filial'],
        ]);

        app(ActivationProposalBulkTaskService::class)->start($project, 100, null);

        $this->postJson(route('platform.activation.proposals.approve', $proposal))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Aceite em massa em andamento — aguarde concluir antes de decidir propostas individualmente.');
    });
});

test('aceite em massa inclui vínculo produto-fornecedor sem review_state pronto', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Vínculos',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        foreach (range(0, 2) as $i) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::ProductSupplier,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Draft,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'product_supplier:bulk:'.$i,
                'payload' => ['supplier_code' => 'SKU-'.$i],
            ]);
        }

        expect(app(ActivationApprovalService::class)
            ->countBulkAcceptApprovable((string) $project->id, null))->toBe(3);
    });
});

test('bulk approve async retorna long running task', function () {
    withTenant(function () {
        Queue::fake();

        config(['activation.bulk_approve.async_threshold' => 2]);

        $project = ActivationProject::query()->create([
            'name' => 'Async payload',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        foreach (range(0, 2) as $i) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::Partner,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'partner:async:'.$i,
                'payload' => ['name' => 'P', 'document' => '12345678901'],
            ]);
        }

        $response = $this->postJson(route('platform.activation.proposals.bulk-approve', $project));

        $response->assertOk()
            ->assertJsonPath('async', true)
            ->assertJsonPath('longRunningTask.type', ActivationProposalBulkTaskService::TYPE)
            ->assertJsonPath('longRunningTask.status', 'running');

        Queue::assertPushed(ActivationBulkApproveProposalsJob::class);
    });
});

test('registrar ciência em massa aceita os achados fiscais, que seguem fora do aceite geral', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Ciência',
            'status' => 'collecting',
            'fiscal_review_status' => 'completed',
        ]);

        foreach (['pis', 'cofins'] as $tax) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::FiscalFinding,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Draft,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'fiscal_finding:'.$tax,
                'payload' => ['title' => 'Alíquota ausente '.$tax],
            ]);
        }

        $approval = app(ActivationApprovalService::class);

        expect($approval->countBulkAcceptApprovable((string) $project->id, null))->toBe(0)
            ->and($approval->acceptApprovablePending((string) $project->id, ActivationProposalKind::FiscalFinding))->toBe(2)
            ->and(ActivationProposal::query()->where('activation_project_id', $project->id)->where('decision', 'accepted')->count())->toBe(2);
    });
});
