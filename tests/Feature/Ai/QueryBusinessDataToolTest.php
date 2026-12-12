<?php

use App\Ai\Tools\Cockpit\QueryBusinessDataTool;
use App\Enums\PartnerType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\User;
use App\Services\Operation\TicketDashboard;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

/**
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function queryBusiness(array $input): array
{
    return json_decode((string) app(QueryBusinessDataTool::class)->handle(new Request($input)), true);
}

function semanticClient(string $name): Partner
{
    return Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => $name,
        'status' => 'active',
        'is_client' => true,
    ]);
}

function semanticTicket(Partner $partner, string $status = 'open', string $issueDate = '2026-11-10', string $type = 'ticket', float $total = 0): CommercialDocument
{
    $document = CommercialDocument::query()->create([
        'type' => $type,
        'status' => $status,
        'issue_date' => $issueDate,
        'total' => $total,
    ]);

    CommercialDocumentParty::query()->create([
        'commercial_document_id' => $document->id,
        'partner_id' => $partner->id,
        'role' => 'customer',
    ]);

    return $document;
}

test('chamados abertos por cliente resolvem "abertos" para o status do banco', function () {
    $alpha = semanticClient('Semântico Alpha');
    $beta = semanticClient('Semântico Beta');
    semanticTicket($alpha);
    semanticTicket($alpha);
    semanticTicket($alpha, 'closed');
    semanticTicket($beta);

    $payload = queryBusiness([
        'entity' => 'chamados',
        'group_by' => ['cliente'],
        'filters' => [
            ['dimension' => 'status', 'values' => ['abertos']],
            ['dimension' => 'cliente', 'values' => ['Semântico']],
        ],
    ]);

    expect($payload)->not->toHaveKey('error')
        ->and($payload['rows'])->toBe([
            ['cliente' => 'Semântico Alpha', 'quantidade' => 2],
            ['cliente' => 'Semântico Beta', 'quantidade' => 1],
        ])
        ->and($payload['totals'])->toBe(['quantidade' => 3])
        ->and($payload['interpretation']['filtros'])->toContain('(open)');
});

test('modo lista devolve registros com rótulos e o total de registros', function () {
    $client = semanticClient('Semântico Lista');
    $first = semanticTicket($client, 'open', '2026-11-01');
    $second = semanticTicket($client, 'closed', '2026-11-20');
    $first->update(['number' => 'CH-LISTA-1']);
    $second->update(['number' => 'CH-LISTA-2']);

    $payload = queryBusiness([
        'entity' => 'chamados',
        'mode' => 'list',
        'fields' => ['numero', 'cliente', 'status'],
        'filters' => [['dimension' => 'cliente', 'values' => ['Semântico Lista']]],
        'limit' => 1,
    ]);

    expect($payload['rows'])->toBe([['numero' => 'CH-LISTA-2', 'cliente' => 'Semântico Lista', 'status' => 'Encerrado']])
        ->and($payload['total_records'])->toBe(2)
        ->and($payload['truncated'])->toBeTrue();
});

test('modo lista rejeita campo inexistente mostrando os disponíveis', function () {
    expect(queryBusiness(['entity' => 'chamados', 'mode' => 'list', 'fields' => ['cor']])['error'])->toContain('Campos disponíveis:');
});

test('status inexistente devolve erro com as opções reais', function () {
    $payload = queryBusiness([
        'entity' => 'chamados',
        'filters' => [['dimension' => 'status', 'values' => ['xpto']]],
    ]);

    expect($payload['error'])->toContain('Opções:')
        ->and($payload['error'])->toContain('(open)');
});

test('agrupamento por status mostra o rótulo do tenant', function () {
    $client = semanticClient('Semântico Status');
    semanticTicket($client);

    $payload = queryBusiness([
        'entity' => 'chamados',
        'group_by' => ['status'],
        'filters' => [['dimension' => 'cliente', 'values' => ['Semântico Status']]],
    ]);

    expect($payload['rows'])->toBe([['status' => 'Aberto', 'quantidade' => 1]]);
});

test('vendas por mês no período, em ordem cronológica', function () {
    $client = semanticClient('Semântico Vendas');
    semanticTicket($client, 'approved', '2025-12-20', 'sale', 999);
    semanticTicket($client, 'approved', '2026-10-05', 'sale', 100);
    semanticTicket($client, 'approved', '2026-11-01', 'sale', 50);
    semanticTicket($client, 'approved', '2026-11-30', 'sale', 25);

    $payload = queryBusiness([
        'entity' => 'vendas',
        'measures' => ['valor', 'quantidade'],
        'group_by' => ['mes'],
        'filters' => [['dimension' => 'cliente', 'values' => ['Semântico Vendas']]],
        'from' => '2026-01-01',
        'to' => '2026-12-31',
    ]);

    expect($payload['rows'])->toBe([
        ['mes' => '2026-10', 'valor' => 100, 'quantidade' => 1],
        ['mes' => '2026-11', 'valor' => 75, 'quantidade' => 2],
    ]);
});

test('contas a receber vencidas por cliente usam o segmento vencidos', function () {
    $client = semanticClient('Semântico Devedor');
    $base = ['type' => 'receivable', 'partner_id' => $client->id, 'description' => 'Teste', 'issue_date' => '2026-10-01'];
    FinancialTitle::query()->create([...$base, 'status' => 'open', 'amount' => 100, 'due_date' => now()->subDays(5)->toDateString()]);
    FinancialTitle::query()->create([...$base, 'status' => 'paid', 'amount' => 70, 'due_date' => now()->subDays(5)->toDateString()]);
    FinancialTitle::query()->create([...$base, 'status' => 'open', 'amount' => 30, 'due_date' => now()->addDays(5)->toDateString()]);

    $payload = queryBusiness([
        'entity' => 'contas_receber',
        'measures' => ['valor'],
        'group_by' => ['parceiro'],
        'segments' => ['vencidos'],
        'filters' => [['dimension' => 'parceiro', 'values' => ['Semântico Devedor']]],
    ]);

    expect($payload['rows'])->toBe([['parceiro' => 'Semântico Devedor', 'valor' => 100]]);
});

test('segmento calculado de SLA usa o mesmo cálculo da tela de chamados', function () {
    $alpha = semanticClient('Semântico SLA');
    $breached = semanticTicket($alpha);
    semanticTicket($alpha);

    $this->mock(TicketDashboard::class, function ($mock) use ($breached) {
        $mock->shouldReceive('slaTicketIds')->andReturn(['breached' => [(string) $breached->id], 'at_risk' => []]);
    });

    $payload = queryBusiness([
        'entity' => 'chamados',
        'group_by' => ['cliente'],
        'segments' => ['sla_violado'],
        'filters' => [['dimension' => 'cliente', 'values' => ['Semântico SLA']]],
    ]);

    expect($payload['rows'])->toBe([['cliente' => 'Semântico SLA', 'quantidade' => 1]])
        ->and(queryBusiness(['entity' => 'chamados', 'segments' => ['sla_em_risco']])['rows'])->toBe([['quantidade' => 0]]);
});

test('pedir SLA como status orienta para o segmento', function () {
    $payload = queryBusiness([
        'entity' => 'chamados',
        'filters' => [['dimension' => 'status', 'values' => ['SLA violado']]],
    ]);

    expect($payload['error'])->toContain('sla_violado');
});

test('dimensão desconhecida e entidade desconhecida explicam o que existe', function () {
    expect(queryBusiness(['entity' => 'chamados', 'group_by' => ['planeta']])['error'])->toContain('Disponíveis:')
        ->and(queryBusiness(['entity' => 'naves'])['error'])->toContain('chamados');
});

test('sem permissão da entidade, a consulta é negada', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);
    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['cockpit.view']);

    expect(queryBusiness(['entity' => 'chamados'])['error'])->toContain('tickets.view');
});

test('contrato do catálogo: toda entidade, medida e dimensão compila e executa', function () {
    $failures = [];

    foreach (config('ai_semantic.entities') as $entityKey => $entity) {
        $runs = [['measures' => array_keys($entity['measures'])]];

        foreach (array_keys($entity['dimensions'] ?? []) as $dimension) {
            $runs[] = ['group_by' => [$dimension], 'measures' => array_keys($entity['measures'])];
        }

        if (isset($entity['date'])) {
            $runs[] = ['group_by' => ['mes'], 'from' => '2026-01-01', 'to' => '2026-12-31'];
        }

        foreach (array_keys($entity['segments'] ?? []) as $segment) {
            $runs[] = ['segments' => [$segment]];
        }

        if (! empty($entity['list'])) {
            $runs[] = ['mode' => 'list'];
            $runs[] = ['mode' => 'list', 'fields' => array_keys($entity['columns'] ?? [])];
        }

        foreach ($runs as $run) {
            $payload = queryBusiness(['entity' => $entityKey, ...$run]);

            if (isset($payload['error'])) {
                $failures[] = "{$entityKey} ".json_encode($run).": {$payload['error']}";
            }
        }
    }

    expect($failures)->toBe([]);
});
