<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationProjectIndexService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('listagem de propostas pendentes é paginada por tipo', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Propostas'], auth()->id());

    for ($i = 0; $i < 30; $i++) {
        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Pending,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => "partner-{$i}",
            'payload' => ['name' => "Parceiro {$i}"],
        ]);
    }

    ActivationProposal::query()->create([
        'activation_project_id' => $project->id,
        'kind' => ActivationProposalKind::Product,
        'status' => ActivationProposalStatus::Pending,
        'match_status' => ActivationProposalMatchStatus::New,
        'natural_key' => 'product-1',
        'payload' => ['name' => 'Produto 1'],
    ]);

    $response = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'proposals_kind' => ActivationProposalKind::Partner->value,
        'proposals_page' => 1,
        'proposals_per_page' => 12,
    ]);

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 12)
            ->where('proposals.total', 30)
            ->where('proposalFilters.kind', ActivationProposalKind::Partner->value)
            ->where('proposalsPendingByKind.'.ActivationProposalKind::Partner->value, 30)
            ->where('proposalsPendingByKind.'.ActivationProposalKind::Product->value, 1)
            ->where('selectedProject.pending_proposals_count', 31));

    $pageTwo = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'proposals_kind' => ActivationProposalKind::Partner->value,
        'proposals_page' => 2,
        'proposals_per_page' => 12,
    ]);

    $pageTwo->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 12)
            ->where('proposals.current_page', 2));
});

test('index do ativador não usa withCount em todos os projetos', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Sidebar'], auth()->id());

    ActivationProposal::query()->create([
        'activation_project_id' => $project->id,
        'kind' => ActivationProposalKind::Partner,
        'status' => ActivationProposalStatus::Pending,
        'match_status' => ActivationProposalMatchStatus::New,
        'natural_key' => 'p1',
        'payload' => ['name' => 'A'],
    ]);

    $response = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
    ]);

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('projects', 1)
            ->where('projects.0.proposals_count', 1)
            ->where('projects.0.files_count', 0));
});

test('propostas produto fornecedor em draft entram na paginação como na contagem', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'SKU fornecedor',
            'status' => 'collecting',
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::ProductSupplier,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Draft,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'product_supplier:123:ABC',
            'payload' => ['supplier_sku' => 'ABC'],
        ]);

        $index = app(ActivationProjectIndexService::class);
        $pendingByKind = $index->pendingProposalsByKind((string) $project->id);

        expect($pendingByKind[ActivationProposalKind::ProductSupplier->value] ?? 0)->toBe(1);

        $request = Request::create('/', 'POST', [
            'proposals_kind' => ActivationProposalKind::ProductSupplier->value,
        ]);

        $page = $index->paginatedPendingProposals($request, $project, $pendingByKind);

        expect($page['paginator']->total())->toBe(1);
    });
});
