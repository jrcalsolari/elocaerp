<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\AgentAutomation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\TicketDetail;
use App\Services\Automation\AgentIntervalTickService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('dispara jobs por chamado na varredura a cada intervalo com evento ticket', function () {
    Queue::fake();

    $branch = Branch::query()->first();

    $ticket = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'TK-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
        'branch_id' => $branch->id,
    ]);

    TicketDetail::query()->create([
        'commercial_document_id' => $ticket->id,
        'assigned_to' => null,
    ]);

    $agent = catalogAgentForTest('chamados-sem-responsavel', [
        'autonomy' => AgentAutonomy::Fix,
        'instructions' => 'x',
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Atribuir chamados',
        'enabled' => true,
        'trigger_config' => [
            'events' => ['ticket.created'],
            'interval_minutes' => 10,
        ],
        'filter_config' => ['unassigned_ticket' => true],
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'last_triggered_at' => Carbon::now()->subHour(),
    ]);

    app(AgentIntervalTickService::class)->tick();

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($automation, $ticket) {
        return $job->automationId === (string) $automation->id
            && $job->commercialDocumentId === (string) $ticket->id;
    });
});
