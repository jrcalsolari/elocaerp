<?php

use App\Enums\AgentAutonomy;
use App\Enums\PartnerType;
use App\Enums\RecordOrigin;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\Partner;
use App\Services\Activation\ActivationApprovalService;
use App\Support\Activation\ActivationExecution;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    Queue::fake();
});

test('aprovação no Implanter Agent suprime automação mas operação normal posterior dispara', function () {
    withTenant(function () {
        $agent = Agent::query()->create([
            'name' => 'Agente teste',
            'instructions' => 'x',
            'autonomy' => AgentAutonomy::Fix,
        ]);

        AgentAutomation::query()->create([
            'agent_id' => $agent->id,
            'name' => 'Fluxo parceiro',
            'flow_graph' => ['nodes' => [], 'edges' => []],
            'trigger_config' => ['events' => ['partner.created']],
            'enabled' => true,
        ]);

        $project = ActivationProject::query()->create(['name' => 'P']);

        $proposal = ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => 'partner',
            'status' => 'pending',
            'match_status' => 'new',
            'natural_key' => 'partner:12345678000199:supplier',
            'payload' => [
                'name' => 'Fornecedor Implanter Agent',
                'document' => '12.345.678/0001-99',
                'is_supplier' => true,
            ],
        ]);

        satisfyActivationFiscalGate($project);

        app(ActivationApprovalService::class)->approve($proposal);

        Queue::assertNothingPushed();

        $partner = Partner::query()->where('document_digits', '12345678000199')->firstOrFail();
        expect($partner->record_origin)->toBe(RecordOrigin::ActivationImport);

        Partner::query()->create([
            'name' => 'Parceiro operacional',
            'type' => PartnerType::Pj,
            'document' => '55443322000190',
            'document_digits' => '55443322000190',
            'status' => 'active',
            'is_client' => true,
        ]);

        Queue::assertPushed(ExecuteAgentWorkflowJob::class);
    });
});

test('record_origin não bloqueia automação fora do ActivationExecution', function () {
    withTenant(function () {
        expect(ActivationExecution::isActive())->toBeFalse();

        $agent = Agent::query()->create([
            'name' => 'Agente teste',
            'instructions' => 'x',
            'autonomy' => AgentAutonomy::Fix,
        ]);

        AgentAutomation::query()->create([
            'agent_id' => $agent->id,
            'name' => 'Fluxo parceiro',
            'flow_graph' => ['nodes' => [], 'edges' => []],
            'trigger_config' => ['events' => ['partner.created']],
            'enabled' => true,
        ]);

        Partner::query()->create([
            'name' => 'Parceiro com origem',
            'type' => PartnerType::Pj,
            'document' => '11222333000181',
            'document_digits' => '11222333000181',
            'record_origin' => RecordOrigin::ActivationImport,
            'is_client' => true,
        ]);

        Queue::assertPushed(ExecuteAgentWorkflowJob::class);
    });
});
