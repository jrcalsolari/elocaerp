<?php

declare(strict_types=1);

use App\Automation\Catalog\DefaultAgentInstructions;
use App\Models\Agent;
use App\Support\Automation\AgentGlobalInstructions;
use App\Support\Automation\AgentInstructionComposer;

it('compõe execução com regras globais e missão do cargo', function (): void {
    $agent = new Agent([
        'name' => 'Teste',
        'instructions' => "## Objetivo\nCuidar de vendas.",
    ]);

    $composed = AgentInstructionComposer::forExecution($agent);

    expect($composed)->toContain(AgentGlobalInstructions::text())
        ->and($composed)->toContain('Cuidar de vendas.');
});

it('missão persistida não inclui regras globais', function (): void {
    $agent = new Agent([
        'instructions' => 'Somente missão.',
    ]);

    expect(AgentInstructionComposer::missionOnly($agent))->toBe('Somente missão.')
        ->and($agent->instructions)->not->toContain('Regras do Gestão Hub');
});

it('instruções de catálogo não duplicam bloco global', function (): void {
    $mission = DefaultAgentInstructions::for('cobrador');

    expect($mission)->not->toContain('Regras do Gestão Hub');
});
