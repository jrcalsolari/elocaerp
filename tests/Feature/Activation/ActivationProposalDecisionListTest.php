<?php

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationProjectIndexService;
use App\Services\Activation\ActivationProposalDecisionService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('proposta aceita some da listagem pendente', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Aceite',
            'status' => 'collecting',
        ]);

        $proposal = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Branch,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'branch:123',
            'payload' => ['name' => 'Filial teste'],
        ]);

        app(ActivationProposalDecisionService::class)->accept($proposal);

        $proposal->refresh();

        expect($proposal->decision)->toBe(ActivationProposalDecision::Accepted);

        $pendingByKind = app(ActivationProjectIndexService::class)->pendingProposalsByKind((string) $project->id);
        $page = app(ActivationProjectIndexService::class)->paginatedPendingProposals(
            request(),
            $project,
            $pendingByKind,
        );

        expect($pendingByKind['branch'] ?? 0)->toBe(0)
            ->and($page['paginator']->total())->toBe(0);
    });
});

test('aceitar proposta via JSON retorna listagem atualizada sem redirect', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Ajax aceite',
            'status' => 'collecting',
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'partner:ajax',
            'payload' => ['name' => 'Parceiro ajax'],
        ]);

        $payment = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::PaymentMethod,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'payment_method:t_pag:1',
            'payload' => ['name' => 'Dinheiro'],
        ]);

        $response = $this->postJson(route('platform.activation.proposals.approve', $payment), [
            'proposals_kind' => ActivationProposalKind::PaymentMethod->value,
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Proposta aceita.')
            ->assertJsonPath('proposalFilters.kind', ActivationProposalKind::PaymentMethod->value)
            ->assertJsonStructure([
                'proposals',
                'proposalsPendingByKind',
                'proposalFilters',
                'selectedProject',
                'journey',
                'fiscalGate',
            ]);

        expect($payment->fresh()->decision)->toBe(ActivationProposalDecision::Accepted);
    });
});
