<?php

declare(strict_types=1);

use App\Support\Automation\FlowGraphWalker;

it('segue ramo sim quando condição passa', function (): void {
    $graph = [
        'nodes' => [
            ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
            ['id' => 'if-1', 'type' => 'if', 'label' => 'Se'],
            ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente'],
            ['id' => 'notify-no', 'type' => 'notify', 'label' => 'Aviso', 'notify' => ['audience' => 'team', 'message' => '']],
        ],
        'edges' => [
            ['from' => 'when-1', 'to' => 'if-1'],
            ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ['from' => 'if-1', 'to' => 'notify-no', 'branch' => 'no'],
        ],
    ];

    $steps = FlowGraphWalker::stepsForCondition($graph, true);

    expect($steps)->toHaveCount(1)
        ->and($steps[0]['id'])->toBe('agent-1')
        ->and(FlowGraphWalker::shouldRunAgent($graph, true))->toBeTrue();
});

it('segue ramo não quando condição falha', function (): void {
    $graph = [
        'nodes' => [
            ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
            ['id' => 'if-1', 'type' => 'if', 'label' => 'Se'],
            ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente'],
            ['id' => 'notify-no', 'type' => 'notify', 'label' => 'Aviso', 'notify' => ['audience' => 'team', 'message' => 'Ops']],
        ],
        'edges' => [
            ['from' => 'when-1', 'to' => 'if-1'],
            ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ['from' => 'if-1', 'to' => 'notify-no', 'branch' => 'no'],
        ],
    ];

    $steps = FlowGraphWalker::stepsForCondition($graph, false);

    expect($steps)->toHaveCount(1)
        ->and($steps[0]['type'])->toBe('notify')
        ->and(FlowGraphWalker::shouldRunAgent($graph, false))->toBeFalse();
});

it('executa várias ações encadeadas no ramo sim', function (): void {
    $graph = [
        'nodes' => [
            ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
            ['id' => 'if-1', 'type' => 'if', 'label' => 'Se'],
            ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente'],
            ['id' => 'notify-1', 'type' => 'notify', 'label' => 'Aviso', 'notify' => ['audience' => 'team', 'message' => 'A']],
            ['id' => 'connection-1', 'type' => 'connection', 'label' => 'API', 'connection_action_id' => 'x'],
        ],
        'edges' => [
            ['from' => 'when-1', 'to' => 'if-1'],
            ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ['from' => 'agent-1', 'to' => 'notify-1'],
            ['from' => 'notify-1', 'to' => 'connection-1'],
        ],
    ];

    $steps = FlowGraphWalker::stepsForCondition($graph, true);

    expect($steps)->toHaveCount(3)
        ->and(collect($steps)->pluck('type')->all())->toBe(['agent', 'notify', 'connection']);
});
