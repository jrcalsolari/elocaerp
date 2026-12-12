<?php

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Entity\CreateEntityRecordTool;
use App\Ai\Tools\Entity\LookupRelatedTool;
use App\Ai\Tools\Entity\QueryEntityTool;
use App\Ai\Tools\Reports\OpenReportTool;
use App\Ai\Tools\Reports\SearchReportCatalogTool;
use App\Ai\Tools\TaxGroups\SimulateFiscalTaxesTool;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\BankSlip;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FieldAbsence;
use App\Models\FieldExpense;
use App\Models\FieldTechnician;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\StatusDefinition;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Webhook;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function platformSpecTool(string $toolClass, string $key): object
{
    $spec = app(EntitySpecCatalog::class)->get($key);

    return new $toolClass($spec, AiAssistantContext::fromArray(['route' => $spec->route]));
}

function runPlatformSpecTool(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true);
}

function copilotTechnician(string $name): FieldTechnician
{
    $partner = Partner::query()->create([
        'legal_name' => $name,
        'name' => $name,
        'type' => 'pf',
        'is_employee' => true,
        'status' => 'active',
    ]);

    return FieldTechnician::query()->create(['partner_id' => $partner->id, 'license_active' => true]);
}

test('novas telas de campo, faturamento e webhooks usam o copiloto genérico', function (string $route, string $key) {
    expect(AiAssistantContext::fromArray(['route' => $route])->screenAgentKey())->toBe($key);
})->with([
    ['field.absences.index', 'field-absences'],
    ['field.expenses.index', 'field-expenses'],
    ['field.form-templates.index', 'field-form-templates'],
    ['field.territories.index', 'field-territories'],
    ['fiscal.billing.index', 'billing-cycles'],
    ['platform.webhooks.index', 'webhooks'],
]);

test('contratos do fiscal usam o copiloto comercial de locações', function () {
    expect(CommercialDocumentScreens::typeForRoute('fiscal.contracts.index'))->toBe(CommercialDocumentType::Rental)
        ->and(CommercialDocumentScreens::screenForType('rental')['route'])->toBe('commercial.rentals.index');
});

test('lookup acha o técnico pelo nome do parceiro e a ausência é registrada', function () {
    $technician = copilotTechnician('Técnica Copiloto Ausência');

    $candidates = runPlatformSpecTool(platformSpecTool(LookupRelatedTool::class, 'field-absences'), [
        'field' => 'field_technician_id',
        'search' => 'Copiloto Ausência',
    ])['candidates'];

    $created = runPlatformSpecTool(platformSpecTool(CreateEntityRecordTool::class, 'field-absences'), [
        'payload' => [
            'field_technician_id' => $candidates[0]['id'],
            'starts_at' => '2027-01-10 00:00',
            'ends_at' => '2027-01-24 23:59',
            'reason' => 'Férias',
        ],
    ]);

    expect($candidates[0])->toMatchArray(['id' => $technician->id, 'partner.name' => 'Técnica Copiloto Ausência'])
        ->and($created['success'] ?? false)->toBeTrue()
        ->and($created['record']['technician'])->toBe('Técnica Copiloto Ausência')
        ->and(FieldAbsence::query()->where('field_technician_id', $technician->id)->exists())->toBeTrue();
});

test('ausência com fim antes do início é rejeitada pelo formulário da tela', function () {
    $technician = copilotTechnician('Técnico Datas Invertidas');

    $result = runPlatformSpecTool(platformSpecTool(CreateEntityRecordTool::class, 'field-absences'), [
        'payload' => ['field_technician_id' => $technician->id, 'starts_at' => '2027-02-10', 'ends_at' => '2027-02-01'],
    ]);

    expect($result['details'])->toHaveKey('ends_at')
        ->and(FieldAbsence::query()->where('field_technician_id', $technician->id)->exists())->toBeFalse();
});

test('despesas mostram a situação do catálogo e totais somados pelo servidor', function () {
    StatusDefinition::query()->updateOrCreate(
        ['entity_type' => EntityType::FieldExpense->value, 'key' => 'submitted'],
        ['label' => 'Aguardando gestor'],
    );
    $technician = copilotTechnician('Técnico Despesas Copiloto');

    foreach ([[120.10, 'submitted'], [79.90, 'submitted'], [50, 'approved']] as [$amount, $status]) {
        FieldExpense::query()->create([
            'field_technician_id' => $technician->id,
            'amount' => $amount,
            'status' => $status,
            'description' => 'Pedágio copiloto',
        ]);
    }

    $payload = runPlatformSpecTool(platformSpecTool(QueryEntityTool::class, 'field-expenses'), ['search' => 'Pedágio copiloto', 'limit' => 1]);
    $submitted = collect($payload['by_status'])->firstWhere('status', 'submitted');

    expect($payload['totals']['amount']['value'])->toEqual(250)
        ->and($payload['returned'])->toBe(1)
        ->and($submitted['status_label'])->toBe('Aguardando gestor')
        ->and($submitted['totals']['amount']['value'])->toEqual(200)
        ->and($payload['rows'][0]['technician'])->toBe('Técnico Despesas Copiloto');
});

test('formulário de campo só aceita tipos de pergunta conhecidos', function () {
    $tool = platformSpecTool(CreateEntityRecordTool::class, 'field-form-templates');

    $invalid = runPlatformSpecTool($tool, ['payload' => ['name' => 'Checklist inválido', 'schema' => [['key' => 'video', 'label' => 'Vídeo', 'type' => 'video']]]]);
    $created = runPlatformSpecTool($tool, ['payload' => ['name' => 'Checklist instalação', 'schema' => [
        ['key' => 'foto_equipamento', 'label' => 'Foto do equipamento', 'type' => 'photo', 'required' => true],
        ['key' => 'assinatura', 'label' => 'Assinatura do cliente', 'type' => 'signature'],
    ]]]);

    expect($invalid['details'])->toHaveKey('schema.0.type')
        ->and($created['success'] ?? false)->toBeTrue()
        ->and($created['record']['schema'])->toHaveCount(2);
});

test('webhook criado pelo copiloto nunca devolve o segredo', function () {
    $result = runPlatformSpecTool(platformSpecTool(CreateEntityRecordTool::class, 'webhooks'), [
        'payload' => ['url' => 'https://example.com/copiloto-hook', 'events' => ['partner.created'], 'secret' => 'segredo-super-forte', 'active' => true],
    ]);

    expect($result['success'] ?? false)->toBeTrue()
        ->and(json_encode($result))->not->toContain('segredo-super-forte')
        ->and($result['record']['has_secret'])->toBeTrue()
        ->and(Webhook::query()->where('url', 'https://example.com/copiloto-hook')->value('event'))->toBe('partner.created');
});

test('consulta de faturamento aceita os campos calculados da tela no TQL', function () {
    $rental = CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => 'active',
        'number' => 'LOC-COPILOTO-FAT',
        'subtotal' => 300,
        'total' => 300,
    ]);

    BillingCycle::query()->create([
        'commercial_document_id' => $rental->id,
        'cycle_number' => 1,
        'period_start' => '2027-03-01',
        'period_end' => '2027-03-31',
        'due_date' => '2027-03-31',
        'amount' => 300,
        'status' => 'pending',
    ]);

    $payload = runPlatformSpecTool(platformSpecTool(QueryEntityTool::class, 'billing-cycles'), [
        'search' => 'LOC-COPILOTO-FAT',
        'tql' => 'has_title = false',
    ]);

    expect($payload['total'])->toBe(1)
        ->and($payload['rows'][0])->toMatchArray(['contract' => 'LOC-COPILOTO-FAT', 'has_title' => false])
        ->and($payload['totals']['amount']['value'])->toEqual(300)
        ->and($payload['rows'][0]['status_label'])->not->toBe('pending');
});

test('visões de despacho usam o copiloto de visitas sem a tool de filtro de lista', function (string $route) {
    $context = AiAssistantContext::fromArray(['route' => $route]);
    $agent = app(ScreenAgentRegistry::class)->get('field-visits')->makeAgent(auth()->user(), $context, []);
    $tools = collect($agent->tools())->map(fn ($tool) => class_basename($tool));

    expect($context->screenAgentKey())->toBe('field-visits')
        ->and($tools->all())->toContain('QueryEntityTool')->not->toContain('ProposeListFilterTool')
        ->and((string) $agent->instructions())->toContain('Visão atual');
})->with(['field.dispatch.calendar', 'field.dispatch.timeline', 'field.dispatch.map', 'field.control-panel.index', 'field.routes.history']);

test('boletos mostram a situação com o nome cadastrado em Status', function () {
    StatusDefinition::query()->updateOrCreate(
        ['entity_type' => EntityType::BankSlip->value, 'key' => 'rejected'],
        ['label' => 'Recusado pelo banco'],
    );
    $title = FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Título boleto copiloto',
        'amount' => 150,
        'due_date' => '2027-04-10',
        'status' => 'open',
    ]);
    $account = FinancialAccount::query()->create(['name' => 'Conta boleto copiloto', 'type' => 'bank', 'bank_code' => '341', 'active' => true]);
    BankSlip::query()->create([
        'financial_title_id' => $title->id,
        'financial_account_id' => $account->id,
        'our_number' => 'NN-COPILOTO-1',
        'status' => 'rejected',
        'is_current' => true,
    ]);

    $payload = runPlatformSpecTool(platformSpecTool(QueryEntityTool::class, 'bank-slips'), ['search' => 'NN-COPILOTO']);

    expect($payload['rows'][0])->toMatchArray(['status_label' => 'Recusado pelo banco', 'title' => 'Título boleto copiloto', 'title_due_date' => '2027-04-10'])
        ->and(collect($payload['by_status'])->firstWhere('status', 'rejected')['status_label'])->toBe('Recusado pelo banco');
});

test('tela de boletos lista as situações a partir do catálogo de Status', function () {
    StatusDefinition::query()->updateOrCreate(
        ['entity_type' => EntityType::BankSlip->value, 'key' => 'paid'],
        ['label' => 'Liquidado'],
    );

    $this->get(route('financial.boletos.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('statusOptions', fn ($options) => collect($options)->contains(fn ($option) => $option['value'] === 'paid' && $option['label'] === 'Liquidado')));
});

test('telas de análise e integração resolvem o copiloto certo', function (string $route, string $key) {
    expect(AiAssistantContext::fromArray(['route' => $route])->screenAgentKey())->toBe($key);
})->with([
    ['automation.agents.index', 'automation-studio'],
    ['platform.report-hub.index', 'report-hub'],
    ['fiscal.simulator.index', 'tax-groups'],
    ['platform.bank-reconciliation.index', 'financial-settlements'],
    ['notifications.index', 'notifications'],
    ['availability.index', 'equipments'],
    ['fiscal.reports.withholdings', 'fiscal-documents'],
    ['field.settings.public-links', 'field-public-links'],
]);

test('copiloto de notificações só lê a caixa do próprio usuário', function () {
    $user = auth()->user();
    $other = TenantMemberAuthorizer::ensureMember(User::factory()->create(['email_verified_at' => now()]));

    UserNotification::query()->create(['tenant_member_id' => TenantMemberAuthorizer::ensureMember($user)->id, 'event_key' => 'ticket.created', 'title' => 'Minha notificação copiloto']);
    UserNotification::query()->create(['tenant_member_id' => $other->id, 'event_key' => 'ticket.created', 'title' => 'Notificação alheia copiloto']);

    $titles = collect(runPlatformSpecTool(platformSpecTool(QueryEntityTool::class, 'notifications'), ['search' => 'copiloto'])['rows'])->pluck('title');

    expect($titles->all())->toBe(['Minha notificação copiloto']);
});

test('hub de relatórios acha o relatório e devolve a ação de abrir', function () {
    $search = json_decode((string) (new SearchReportCatalogTool)->handle(new Request(['query' => 'relatório de clientes'])), true);
    $first = $search['reports'][0] ?? null;
    $open = json_decode((string) (new OpenReportTool)->handle(new Request(['report_id' => $first['id'] ?? ''])), true);
    $missing = json_decode((string) (new OpenReportTool)->handle(new Request(['report_id' => 'relatorio-inexistente'])), true);

    expect($first['id'] ?? null)->toBe('cadastros.clientes')
        ->and($open['ui_actions'][0])->toMatchArray(['type' => 'open_record', 'report_id' => $first['id']])
        ->and($missing)->toHaveKey('error');
});

test('simulador fiscal do copiloto usa o motor de impostos da tela', function () {
    $tool = new SimulateFiscalTaxesTool;

    $result = json_decode((string) $tool->handle(new Request(['base_amount' => 1000, 'scenario' => 'uniao'])), true);
    $invalid = json_decode((string) $tool->handle(new Request(['base_amount' => -5])), true);

    expect($result['result']['withholding_amount'])->toEqual(94.5)
        ->and($invalid['details'])->toHaveKey('base_amount');
});

test('conciliação mostra as linhas do extrato ao agente de baixas e libera a consulta de títulos', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'platform.bank-reconciliation.index',
        'bank_statement' => [
            ['date' => '2027-05-02', 'amount' => 1520.5, 'memo' => 'PIX CLIENTE ACME <b>LTDA</b>', 'matched_title_id' => null],
            ['date' => 'lixo', 'amount' => 'não é número'],
        ],
    ]);
    $agent = app(ScreenAgentRegistry::class)->get('financial-settlements')->makeAgent(auth()->user(), $context, []);
    $tools = collect($agent->tools())->map(fn ($tool) => class_basename($tool));

    expect($context->bankStatementLines())->toHaveCount(1)
        ->and((string) $agent->instructions())->toContain('PIX CLIENTE ACME LTDA')->toContain('1.520,50')
        ->and($tools->all())->toContain('QueryFinancialTitlesTool', 'SettleFinancialTitleTool');
});
