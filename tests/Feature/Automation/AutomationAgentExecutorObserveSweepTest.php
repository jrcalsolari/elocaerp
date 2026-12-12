<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Automation\AutomationAgentExecutor;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('varredura Observe entrega resumo determinístico com identificadores', function () {
    $number = 'CH-EXEC-'.uniqid();

    $ticket = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => $number,
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
    ]);

    $ticket->forceFill([
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ])->save();

    $agent = catalogAgentForTest('chamado-sem-atualizacao', [
        'autonomy' => AgentAutonomy::Observe,
    ]);

    $result = app(AutomationAgentExecutor::class)->execute($agent, null);

    expect($result['steps'])->toContain('Varredura entregue por consulta determinística (autonomia Só apontar).')
        ->and($result['summary'])->toContain($number)
        ->and($result['summary'])->not->toMatch('/não foi possível identificar/i');
});
