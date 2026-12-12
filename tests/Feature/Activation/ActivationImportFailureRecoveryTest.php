<?php

use App\Enums\ActivationImplantationPhase;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationImplantationJourneyService;
use App\Services\Activation\ActivationImportCommitTaskService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config(['activation.defer_erp_commit' => true]);
});

test('falha na importação reabre propostas commit_failed e mantém etapa confirmação', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Recovery',
            'status' => 'collecting',
            'implantation_phase' => ActivationImplantationPhase::Failed,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::PaymentMethod,
            'status' => ActivationProposalStatus::Pending,
            'decision' => ActivationProposalDecision::CommitFailed,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'payment_method:recover',
            'payload' => ['name' => 'PIX'],
        ]);

        app(ActivationImportCommitTaskService::class)->failWithRecovery(
            $project,
            'Erro simulado',
        );

        $project->refresh();

        expect($project->implantation_phase)->toBe(ActivationImplantationPhase::Confirmation)
            ->and($project->proposals()->first()->decision)->toBe(ActivationProposalDecision::Accepted);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project->fresh());

        expect($journey['current_step'])->toBe('confirmacao');
    });
});

test('dismiss limpa long running task após falha', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Dismiss',
            'status' => 'collecting',
        ]);

        app(ActivationImportCommitTaskService::class)->fail($project, 'Falhou');

        app(ActivationImportCommitTaskService::class)->dismiss($project->fresh());

        expect($project->fresh()->long_running_task)->toBeNull();
    });
});
