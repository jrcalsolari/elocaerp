<?php

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Jobs\Activation\ActivationImportCommitJob;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationImportCommitService;
use App\Services\Activation\ActivationImportCommitTaskService;
use App\Services\Activation\ActivationProposalBulkTaskService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config([
        'activation.defer_erp_commit' => true,
        'activation.import_commit.chunk_size' => 3,
    ]);
});

test('import commit job enfileira próximo chunk enquanto restam propostas aceitas', function () {
    withTenant(function () {
        Queue::fake();

        $project = ActivationProject::query()->create([
            'name' => 'Import chunks',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        foreach (range(0, 4) as $i) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::PaymentMethod,
                'status' => ActivationProposalStatus::Pending,
                'decision' => ActivationProposalDecision::Accepted,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'payment_method:chunk:'.$i,
                'payload' => ['name' => 'Forma '.$i, 't_pag' => (string) $i],
            ]);
        }

        app(ActivationImportCommitTaskService::class)->start($project, 5);

        $job = new ActivationImportCommitJob((string) tenant('id'), (string) $project->id);
        app()->call([$job, 'handle']);

        expect($project->fresh()->long_running_task['done'] ?? 0)->toBe(3)
            ->and(app(ActivationImportCommitService::class)->countPendingImport($project->fresh()))->toBe(2);

        Queue::assertPushed(ActivationImportCommitJob::class);
    });
});

test('não inicia import commit com aceite em massa rodando', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Lock import',
            'status' => 'collecting',
        ]);

        app(ActivationProposalBulkTaskService::class)->start($project, 10, null);

        $this->post(route('platform.activation.projects.import-commit', $project))
            ->assertSessionHasErrors('activation');
    });
});
