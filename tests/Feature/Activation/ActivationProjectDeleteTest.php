<?php

use App\Enums\ActivationProjectStatus;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('projeto sem aprovações pode ser excluído', function () {
    withTenant(function () {
        $project = app(ActivationProjectService::class)->create(
            ['name' => 'Descartável'],
            auth()->id(),
        );

        $this->delete(route('platform.activation.projects.destroy', $project))
            ->assertRedirect(route('platform.activation.index'))
            ->assertSessionHas('success');

        expect(ActivationProject::query()->find($project->id))->toBeNull();
    });
});

test('projeto em coleta com proposta aprovada ainda pode ser excluído', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Com aprovação',
            'status' => ActivationProjectStatus::Collecting,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Approved,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'partner:test',
            'payload' => ['name' => 'Test'],
        ]);

        $this->delete(route('platform.activation.projects.destroy', $project))
            ->assertRedirect(route('platform.activation.index'))
            ->assertSessionHas('success');

        expect(ActivationProject::query()->find($project->id))->toBeNull();
    });
});

test('projeto pronto com proposta aprovada não pode ser excluído', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Pronto',
            'status' => ActivationProjectStatus::Ready,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Partner,
            'status' => ActivationProposalStatus::Approved,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'partner:ready',
            'payload' => ['name' => 'Test'],
        ]);

        $this->delete(route('platform.activation.projects.destroy', $project))
            ->assertRedirect()
            ->assertSessionHasErrors('delete');

        expect(ActivationProject::query()->find($project->id))->not->toBeNull();
    });
});

test('projetos rejeitados apenas em propostas ainda podem ser excluídos', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Só rejeitadas',
            'status' => ActivationProjectStatus::Draft,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Product,
            'status' => ActivationProposalStatus::Rejected,
            'match_status' => ActivationProposalMatchStatus::Conflict,
            'natural_key' => 'product:test',
            'payload' => ['name' => 'X'],
        ]);

        $this->delete(route('platform.activation.projects.destroy', $project))->assertRedirect();

        expect(ActivationProject::query()->find($project->id))->toBeNull();
    });
});
