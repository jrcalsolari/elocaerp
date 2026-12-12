<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('cria agente customizado e redireciona para a aba agentes', function (): void {
    $response = $this->post(route('automation.agents.store'), [
        'name' => 'Agente de teste UX',
        'instructions' => 'Avisar o comercial quando faltar transportadora.',
        'autonomy' => 'fix',
    ]);

    $response
        ->assertRedirect(route('automation.agents.index'))
        ->assertSessionHas('success')
        ->assertSessionHas('automation_agents_tab', 'agents');

    $this->assertDatabaseHas('agents', [
        'name' => 'Agente de teste UX',
        'enabled' => false,
    ]);
});

it('valida instruções da missão em português', function (): void {
    $response = $this->from(route('automation.agents.index'))
        ->post(route('automation.agents.store'), [
            'name' => 'Sem missão',
            'instructions' => '',
            'autonomy' => 'fix',
        ]);

    $response
        ->assertRedirect(route('automation.agents.index'))
        ->assertSessionHasErrors(['instructions' => 'O campo instruções da missão é obrigatório.']);
});
