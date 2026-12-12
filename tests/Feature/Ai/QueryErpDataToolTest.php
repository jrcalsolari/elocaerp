<?php

use App\Ai\Tools\Cockpit\GetCockpitDrilldownTool;
use App\Ai\Tools\Cockpit\GetCockpitTabMetricsTool;
use App\Ai\Tools\Cockpit\GetErpSchemaTool;
use App\Ai\Tools\Cockpit\QueryErpDataTool;
use App\Enums\PartnerType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use App\Models\User;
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
function queryErpData(array $input): array
{
    return json_decode((string) app(QueryErpDataTool::class)->handle(new Request($input)), true);
}

function createTicketFor(Partner $partner, string $issueDate = '2026-11-10', string $type = 'ticket'): CommercialDocument
{
    $document = CommercialDocument::query()->create([
        'type' => $type,
        'status' => 'open',
        'issue_date' => $issueDate,
    ]);

    CommercialDocumentParty::query()->create([
        'commercial_document_id' => $document->id,
        'partner_id' => $partner->id,
        'role' => 'customer',
    ]);

    return $document;
}

function createClient(string $name): Partner
{
    return Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => $name,
        'status' => 'active',
        'is_client' => true,
    ]);
}

/**
 * @param  list<string>  $clientNames
 * @return array<string, mixed>
 */
function ticketsByClientQuery(array $clientNames, array $overrides = []): array
{
    return array_replace([
        'table' => 'commercial_documents',
        'joins' => [
            ['table' => 'commercial_document_parties', 'left_column' => 'commercial_documents.id', 'right_column' => 'commercial_document_parties.commercial_document_id'],
            ['table' => 'partners', 'left_column' => 'commercial_document_parties.partner_id', 'right_column' => 'partners.id'],
        ],
        'filters' => [
            ['column' => 'commercial_documents.type', 'op' => '=', 'value' => 'ticket'],
            ['column' => 'commercial_document_parties.role', 'op' => 'in', 'values' => ['customer', 'client']],
            ['column' => 'partners.name', 'op' => 'in', 'values' => $clientNames],
        ],
        'group_by' => [['column' => 'partners.name']],
        'aggregates' => [['fn' => 'count', 'alias' => 'chamados']],
    ], $overrides);
}

function actingAsUserWithPermissions(array $permissions): User
{
    $user = User::factory()->create();
    actingAsTenantUser($user);
    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions($permissions);

    return $user;
}

test('conta chamados agrupados por cliente', function () {
    $alpha = createClient('Cliente Alpha IA');
    $beta = createClient('Cliente Beta IA');
    createTicketFor($alpha);
    createTicketFor($alpha);
    createTicketFor($alpha);
    createTicketFor($beta);
    createTicketFor($beta, type: 'sale');

    $payload = queryErpData(ticketsByClientQuery(['Cliente Alpha IA', 'Cliente Beta IA']));

    expect($payload)->not->toHaveKey('error')
        ->and($payload['rows'])->toBe([
            ['partners_name' => 'Cliente Alpha IA', 'chamados' => 3],
            ['partners_name' => 'Cliente Beta IA', 'chamados' => 1],
        ])
        ->and($payload['truncated'])->toBeFalse();
});

test('ignora documentos excluídos (soft delete)', function () {
    $alpha = createClient('Cliente Gama IA');
    createTicketFor($alpha);
    createTicketFor($alpha)->delete();

    $payload = queryErpData(ticketsByClientQuery(['Cliente Gama IA']));

    expect($payload['rows'])->toBe([['partners_name' => 'Cliente Gama IA', 'chamados' => 1]]);
});

test('agrupa por mês com bucket de data e rotula o tipo', function () {
    $client = createClient('Cliente Mensal IA');
    createTicketFor($client, '2026-10-05');
    createTicketFor($client, '2026-11-01');
    createTicketFor($client, '2026-11-20');

    $payload = queryErpData(ticketsByClientQuery(['Cliente Mensal IA'], [
        'group_by' => [
            ['column' => 'commercial_documents.issue_date', 'bucket' => 'month', 'alias' => 'mes'],
            ['column' => 'commercial_documents.type'],
        ],
        'order_by' => [['by' => 'mes', 'direction' => 'asc']],
    ]));

    expect($payload['rows'])->toBe([
        ['mes' => '2026-10', 'type' => 'ticket', 'type_label' => 'Chamado', 'chamados' => 1],
        ['mes' => '2026-11', 'type' => 'ticket', 'type_label' => 'Chamado', 'chamados' => 2],
    ]);
});

test('corta o limite no teto e sinaliza truncated', function () {
    config(['ai_data_query.limits.max_rows' => 2]);

    foreach (['Lim A IA', 'Lim B IA', 'Lim C IA'] as $name) {
        createTicketFor(createClient($name));
    }

    $payload = queryErpData(ticketsByClientQuery(['Lim A IA', 'Lim B IA', 'Lim C IA'], ['limit' => 500]));

    expect($payload['row_count'])->toBe(2)
        ->and($payload['truncated'])->toBeTrue()
        ->and($payload['applied']['limit_capped'])->toBeTrue();
});

test('junta a mesma tabela duas vezes com alias (cliente e vendedor)', function () {
    $client = createClient('Cliente Alias IA');
    $seller = createClient('Vendedor Alias IA');
    $document = createTicketFor($client);
    CommercialDocumentParty::query()->create([
        'commercial_document_id' => $document->id,
        'partner_id' => $seller->id,
        'role' => 'salesperson',
    ]);

    $payload = queryErpData([
        'table' => 'commercial_documents',
        'joins' => [
            ['table' => 'commercial_document_parties', 'alias' => 'parte_cliente', 'left_column' => 'commercial_documents.id', 'right_column' => 'parte_cliente.commercial_document_id'],
            ['table' => 'partners', 'alias' => 'cliente', 'left_column' => 'parte_cliente.partner_id', 'right_column' => 'cliente.id'],
            ['table' => 'commercial_document_parties', 'alias' => 'parte_vendedor', 'left_column' => 'commercial_documents.id', 'right_column' => 'parte_vendedor.commercial_document_id'],
            ['table' => 'partners', 'alias' => 'vendedor', 'left_column' => 'parte_vendedor.partner_id', 'right_column' => 'vendedor.id'],
        ],
        'filters' => [
            ['column' => 'commercial_documents.type', 'op' => '=', 'value' => 'ticket'],
            ['column' => 'parte_cliente.role', 'op' => '=', 'value' => 'customer'],
            ['column' => 'parte_vendedor.role', 'op' => '=', 'value' => 'salesperson'],
            ['column' => 'cliente.name', 'op' => '=', 'value' => 'Cliente Alias IA'],
        ],
        'group_by' => [['column' => 'cliente.name'], ['column' => 'vendedor.name']],
        'aggregates' => [['fn' => 'count', 'alias' => 'chamados']],
    ]);

    expect($payload)->not->toHaveKey('error')
        ->and($payload['rows'])->toBe([
            ['cliente_name' => 'Cliente Alias IA', 'vendedor_name' => 'Vendedor Alias IA', 'chamados' => 1],
        ]);
});

test('no join com alias aceita o nome real da tabela juntada e ordena por coluna agrupada', function () {
    $client = createClient('Cliente Nome Real IA');
    createTicketFor($client);
    createTicketFor($client);

    $payload = queryErpData([
        'table' => 'commercial_documents',
        'joins' => [
            ['table' => 'commercial_document_parties', 'left_column' => 'commercial_documents.id', 'right_column' => 'commercial_document_parties.commercial_document_id'],
            ['table' => 'partners', 'alias' => 'cliente', 'left_column' => 'commercial_document_parties.partner_id', 'right_column' => 'partners.id'],
        ],
        'filters' => [
            ['column' => 'commercial_documents.type', 'op' => '=', 'value' => 'ticket'],
            ['column' => 'partners.name', 'op' => '=', 'value' => 'Cliente Nome Real IA'],
        ],
        'group_by' => [['column' => 'commercial_documents.issue_date', 'bucket' => 'month', 'alias' => 'mes'], ['column' => 'cliente.name']],
        'aggregates' => [['fn' => 'count', 'alias' => 'chamados']],
        'order_by' => [['by' => 'cliente.name', 'direction' => 'asc']],
    ]);

    expect($payload)->not->toHaveKey('error')
        ->and($payload['rows'])->toBe([['mes' => '2026-11', 'cliente_name' => 'Cliente Nome Real IA', 'chamados' => 2]]);
});

test('alias repetido ou igual ao nome de outra tabela é rejeitado', function () {
    $payload = queryErpData([
        'table' => 'partners',
        'joins' => [['table' => 'partner_contacts', 'alias' => 'products', 'left_column' => 'partners.id', 'right_column' => 'products.partner_id']],
        'aggregates' => [['fn' => 'count']],
    ]);

    expect($payload['error'])->toContain('já está em uso');
});

test('resultado vazio por valor inexistente devolve os valores reais da coluna', function () {
    $client = createClient('Cliente Hint IA');
    createTicketFor($client);

    $query = ticketsByClientQuery(['Cliente Hint IA']);
    $query['filters'][] = ['column' => 'commercial_documents.status', 'op' => '=', 'value' => 'active'];

    $payload = queryErpData($query);

    expect($payload['rows'])->toBe([])
        ->and(array_column($payload['hints']['commercial_documents.status'], 'value'))->toContain('open')
        ->and($payload)->toHaveKey('hint_message');
});

test('exige filtro de type em commercial_documents', function () {
    $payload = queryErpData([
        'table' => 'commercial_documents',
        'aggregates' => [['fn' => 'count']],
    ]);

    expect($payload['error'])->toContain('Filtro obrigatório em commercial_documents.type');
});

test('tabela-filha exige a tabela-mãe na consulta', function () {
    $payload = queryErpData([
        'table' => 'commercial_document_parties',
        'aggregates' => [['fn' => 'count']],
    ]);

    expect($payload['error'])->toContain('só pode ser consultada junto com commercial_documents');
});

test('rejeita tabela fora da allowlist e coluna negada', function () {
    expect(queryErpData(['table' => 'users', 'select' => ['users.email']])['error'])
        ->toContain('não está disponível');

    expect(queryErpData(['table' => 'partners', 'select' => ['partners.password']])['error'])
        ->toContain('não existe ou não pode ser consultada');
});

test('rejeita join sem relação de FK', function () {
    $payload = queryErpData([
        'table' => 'partners',
        'joins' => [['table' => 'products', 'left_column' => 'partners.id', 'right_column' => 'products.id']],
        'aggregates' => [['fn' => 'count']],
    ]);

    expect($payload['error'])->toContain('Não existe relação (FK)');
});

test('sem tickets.view não consulta chamados', function () {
    actingAsUserWithPermissions(['cockpit.view', 'partners.clients.view']);

    $payload = queryErpData(ticketsByClientQuery(['Qualquer']));

    expect($payload['error'])->toContain('tickets.view');
});

test('com tickets.view não consulta vendas sem commercial.sales.view', function () {
    actingAsUserWithPermissions(['cockpit.view', 'tickets.view', 'partners.clients.view']);

    expect(queryErpData(ticketsByClientQuery(['Qualquer'])))->not->toHaveKey('error');

    $sales = ticketsByClientQuery(['Qualquer']);
    $sales['filters'][0]['value'] = 'sale';

    expect(queryErpData($sales)['error'])->toContain('commercial.sales.view');
});

test('GetErpSchemaTool funciona só com cockpit.view e omite tabelas sem permissão', function () {
    actingAsUserWithPermissions(['cockpit.view', 'tickets.view']);

    $payload = json_decode((string) app(GetErpSchemaTool::class)->handle(new Request([
        'tables' => ['commercial_documents', 'partners'],
    ])), true);

    expect($payload)->not->toHaveKey('error')
        ->and($payload['tables'])->toHaveKey('commercial_documents')
        ->and($payload['tables'])->toHaveKey('commercial_document_parties')
        ->and($payload['tables'])->not->toHaveKey('partners')
        ->and($payload['notes'])->toContain('commercial_document_parties: consulte sempre com join em commercial_documents.');
});

test('aba atendimentos e drilldowns tickets_* exigem tickets.view', function () {
    actingAsUserWithPermissions(['cockpit.view', 'tickets.view']);

    $tab = json_decode((string) app(GetCockpitTabMetricsTool::class)->handle(new Request(['tab_id' => 'atendimentos'])), true);
    $drilldown = json_decode((string) app(GetCockpitDrilldownTool::class)->handle(new Request(['scope' => 'tickets_open'])), true);

    expect($tab['error'] ?? null)->toBeNull()
        ->and($drilldown['error'] ?? null)->toBeNull();
});
