<?php

declare(strict_types=1);

use App\Models\AgentAutomation;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function storeFlow(string $name): AgentAutomation
{
    test()->post(route('automation.flows.store'), [
        'name' => $name,
        'trigger_config' => [
            'events' => [],
            'schedule' => ['mode' => 'simple', 'poll_minutes' => null],
        ],
    ])->assertRedirect();

    return AgentAutomation::query()->where('name', $name)->firstOrFail();
}

it('bloqueia ciclo de subfluxo ao salvar', function (): void {
    $flowA = storeFlow('Fluxo A');
    $flowB = storeFlow('Fluxo B');

    $response = $this->from(route('automation.agents.index'))
        ->put(route('automation.flows.update', $flowA), [
            'flow_graph' => [
                'nodes' => [
                    ['id' => 'when-a', 'type' => 'when', 'label' => 'Quando'],
                    ['id' => 'sub-b', 'type' => 'flow', 'label' => 'Chama B', 'target_flow_id' => $flowB->id],
                ],
                'edges' => [
                    ['from' => 'when-a', 'to' => 'sub-b'],
                ],
            ],
        ]);

    $response->assertRedirect();

    $response = $this->from(route('automation.agents.index'))
        ->put(route('automation.flows.update', $flowB), [
            'flow_graph' => [
                'nodes' => [
                    ['id' => 'when-b', 'type' => 'when', 'label' => 'Quando'],
                    ['id' => 'sub-a', 'type' => 'flow', 'label' => 'Chama A', 'target_flow_id' => $flowA->id],
                ],
                'edges' => [
                    ['from' => 'when-b', 'to' => 'sub-a'],
                ],
            ],
        ]);

    $response->assertSessionHasErrors('flow_graph');
});
