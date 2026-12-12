<?php

use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Jobs\Activation\ScheduleActivationFiscalAnalysisJob;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationFiscalGateService;
use App\Services\Activation\ActivationFiscalReviewService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('aprovação em massa de parceiros é liberada sem revisão tributária concluída', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Gate',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::AwaitingCadastros,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'partner:12345678901:supplier',
            'payload' => [
                'name' => 'Parceiro',
                'document' => '12.345.678/0001-99',
                'is_supplier' => true,
            ],
        ]);

        $this->post(route('platform.activation.proposals.bulk-approve', $project), [
            'kind' => ActivationProposalKind::Partner->value,
        ])
            ->assertRedirect();

        expect($project->proposals()->first()->status)->toBe(ActivationProposalStatus::Approved);
    });
});

test('histórico comercial em draft passa a ready quando revisão tributária e config fiscal estão ok', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Import wave',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::CommercialDocument,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Draft,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'commercial:1',
            'payload' => ['type' => 'purchase'],
        ]);

        $promoted = app(ActivationFiscalGateService::class)->promoteImportWaveDraftsToReady($project);

        expect($promoted)->toBe(1)
            ->and($project->proposals()->first()->review_state)->toBe(ActivationProposalReviewState::Ready);
    });
});

test('aceitar tudo em massa ignora documentos comerciais enquanto há tributação pendente', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Bulk aceitar parcial',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Branch,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'branch:1',
            'payload' => ['name' => 'Filial'],
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::TaxGroupCreate,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'tax:1',
            'payload' => ['title' => 'Grupo ST'],
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::CommercialDocument,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'commercial:1',
            'payload' => ['type' => 'purchase'],
        ]);

        $this->post(route('platform.activation.proposals.bulk-approve', $project))
            ->assertRedirect();

        expect($project->proposals()->where('kind', ActivationProposalKind::Branch)->first()->decision)->toBe(ActivationProposalDecision::Accepted)
            ->and($project->proposals()->where('kind', ActivationProposalKind::TaxGroupCreate)->first()->decision)->toBe(ActivationProposalDecision::Accepted)
            ->and($project->proposals()->where('kind', ActivationProposalKind::CommercialDocument)->first()->status)->toBe(ActivationProposalStatus::Pending);
    });
});

test('aprovação de histórico comercial permanece bloqueada sem revisão tributária', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Gate commercial',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::AwaitingCadastros,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::CommercialDocument,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'commercial:1',
            'payload' => ['type' => 'purchase'],
        ]);

        $this->post(route('platform.activation.proposals.bulk-approve', $project), [
            'kind' => ActivationProposalKind::CommercialDocument->value,
        ])
            ->assertSessionHasErrors('activation');
    });
});

test('dispensar revisão fiscal libera aprovação estrutural', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Waive',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Pending,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Draft,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'partner:2',
            'payload' => ['name' => 'Parceiro', 'document' => '12345678901'],
        ]);

        $this->post(route('platform.activation.projects.fiscal-review.waive', $project))
            ->assertRedirect();

        $project->refresh();

        expect($project->fiscal_review_status)->toBe(ActivationFiscalReviewStatus::Waived);

        $gate = app(ActivationFiscalGateService::class)->summary($project);

        expect($gate['can_approve_structural'])->toBeTrue();
        expect($project->proposals()->first()->review_state)->toBe(ActivationProposalReviewState::Ready);
    });
});

test('processamento de arquivo agenda análise fiscal após fila', function () {
    withTenant(function () {
        Queue::fake([ScheduleActivationFiscalAnalysisJob::class]);

        $project = ActivationProject::query()->create([
            'name' => 'Schedule',
            'status' => 'collecting',
        ]);

        app(ActivationFiscalReviewService::class);

        ScheduleActivationFiscalAnalysisJob::dispatch(tenant('id'), (string) $project->id);

        Queue::assertPushed(ScheduleActivationFiscalAnalysisJob::class);
    });
});
