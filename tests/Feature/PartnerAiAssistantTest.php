<?php

use App\Ai\Agents\PartnerCopilotAgent;
use App\Ai\Catalog\PartnerAgentSchema;
use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Ai\Support\PartnerLookupResolver;
use App\Ai\Support\PartnerPartialUpdateMerger;
use App\Ai\Support\PartnerPayloadValidator;
use App\Ai\Tools\CreatePartnerTool;
use App\Ai\Tools\GetPartnerSchemaTool;
use App\Ai\Tools\LookupCnpjTool;
use App\Ai\Tools\LookupPartnersTool;
use App\Ai\Tools\ProposeListFilterTool;
use App\Ai\Tools\QueryPartnersTool;
use App\Ai\Tools\UpdatePartnerTool;
use App\Enums\PartnerRoleKind;
use App\Models\AiConversation;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use App\Models\PartnerOrigin;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiChatService;
use App\Services\Partner\PartnerInsightService;
use App\Services\Partner\PartnerService;
use App\Support\Cache\IntegrationCache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Transcription;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'admin@gestaohub.test')->first()
        ?? User::factory()->create();

    if (! tenancy()->initialized) {
        $tenant = Tenant::query()->find('demo');

        if ($tenant) {
            tenancy()->initialize($tenant);
        }
    }

    if (! $user->hasRole('admin')) {
        $user->assignRole('admin');
    }

    test()->actingAs($user);
});

test('partner field catalog inclui aliases e campos por papel', function () {
    actingAsTenantUser();

    $catalog = app(PartnerFieldCatalog::class)->build(PartnerRoleKind::Client);
    $keys = collect($catalog)->pluck('key');

    expect($keys)->toContain('legal_name', 'document', 'partner_origin_id', 'contacts', 'credit_limit');

    $legalName = collect($catalog)->firstWhere('key', 'legal_name');
    expect($legalName['label'])->toBe('Razão social')
        ->and($legalName['aliases'])->toContain('razao social');
});

test('lead proíbe documento no catálogo de validação', function () {
    actingAsTenantUser();

    $validator = app(PartnerPayloadValidator::class);
    $result = $validator->validate([
        'type' => 'pj',
        'name' => 'Lead Teste',
        'legal_name' => 'Lead Teste',
        'document' => '11222333000181',
        'is_lead' => true,
        'status' => 'active',
    ], PartnerRoleKind::Lead);

    expect($result['valid'])->toBeFalse();
});

test('lookup_cnpj tool consulta receitaws', function () {
    actingAsTenantUser();

    IntegrationCache::repository()->clear();

    $cnpj = '33444555000166';

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa IA LTDA',
            'fantasia' => 'Empresa IA',
            'cnpj' => $cnpj,
            'email' => 'contato@empresa.com',
            'telefone' => '11 99999-0000',
            'cep' => '01310100',
            'logradouro' => 'Av Paulista',
            'numero' => '1000',
            'bairro' => 'Bela Vista',
            'municipio' => 'São Paulo',
            'uf' => 'SP',
            'natureza_juridica' => '206-2',
        ]),
        'viacep.com.br/*' => Http::response([
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'ibge' => '3550308',
        ]),
    ]);

    $tool = new LookupCnpjTool(new AiAssistantContext);
    $result = json_decode($tool->handle(new Request(['cnpj' => $cnpj])), true);

    expect($result)->toHaveKey('source')
        ->and($result['source'])->toBe('receitaws')
        ->and($result['data']['legal_name'])->toBe('Empresa IA LTDA');
});

test('resolve lookups traduz origem por nome', function () {
    actingAsTenantUser();

    $origin = PartnerOrigin::query()->create(['name' => 'Feira Comercial Teste IA '.uniqid(), 'active' => true]);

    $resolver = app(PartnerLookupResolver::class);
    $result = $resolver->resolve(['partner_origin' => $origin->name]);

    expect($result['payload']['partner_origin_id'])->toBe($origin->id)
        ->and($result['unresolved'])->toBeEmpty();
});

test('propose_list_filter rejeita campo inválido', function () {
    actingAsTenantUser();

    $tool = new ProposeListFilterTool(new AiAssistantContext);
    $result = json_decode($tool->handle(new Request(['tql' => 'campo_inexistente = "x"'])), true);

    expect($result)->toHaveKey('error');
});

test('propose_list_filter aceita tql válido', function () {
    actingAsTenantUser();

    $tool = new ProposeListFilterTool(new AiAssistantContext);
    $result = json_decode($tool->handle(new Request(['tql' => 'status = "active"'])), true);

    expect($result['tql'])->toBe('status = "active"')
        ->and($result['ui_actions'][0]['type'])->toBe('apply_tql');
});

test('query_partners retorna dados sem aplicar filtro na tela', function () {
    actingAsTenantUser();

    Partner::query()->first()?->update(['status' => 'active']);

    $tool = new QueryPartnersTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request(['tql' => 'status = "active"'])), true);

    expect($result)->toHaveKeys(['total', 'showing', 'partners'])
        ->and($result['total'])->toBeGreaterThan(0)
        ->and($result)->not->toHaveKey('ui_actions');
});

test('query_partners respeita papel da tela', function () {
    actingAsTenantUser();

    $tool = new QueryPartnersTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([])), true);

    expect($result['role'])->toBe('clients')
        ->and($result['total'])->toBeGreaterThan(0);
});

test('query_partners filtra por cidade do endereço principal', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Cliente Cidade Teste IA',
        'legal_name' => 'Cliente Cidade Teste IA LTDA',
        'is_client' => true,
        'status' => 'active',
    ]);

    $partner->addresses()->create([
        'type' => 'main',
        'city' => 'ITATINGA',
        'state' => 'SP',
        'street' => 'Rua Teste',
        'number' => '1',
        'is_primary' => true,
    ]);

    $tool = new QueryPartnersTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request(['city' => 'Itatinga'])), true);

    expect($result['total'])->toBeGreaterThan(0)
        ->and(collect($result['partners'])->pluck('name'))->toContain('Cliente Cidade Teste IA');
});

test('partner agent schema inclui campos tql de endereco e guia de tools', function () {
    $schema = app(PartnerAgentSchema::class)->build(PartnerRoleKind::Client);

    $tqlKeys = collect($schema['consulta']['tql_fields'])->pluck('key');
    $addressTypes = collect($schema['relacionamentos']['collections']['addresses']['address_types'])->pluck('name');
    $addressesField = collect($schema['cadastro']['fields'])->firstWhere('key', 'addresses');
    $typeField = collect($addressesField['children'] ?? [])->firstWhere('key', 'type');

    expect($schema)->toHaveKeys(['cadastro', 'relacionamentos', 'fluxo_operacional', 'consulta', 'identificacao_parceiro', 'tools', 'rules', 'confirmacao_ui'])
        ->and($schema['identificacao_parceiro'])->toHaveKeys(['memoria_conversacao', 'fluxos', 'erros_comuns'])
        ->and($schema['relacionamentos']['collections'])->toHaveKeys(['addresses', 'contacts', 'bank_accounts'])
        ->and($schema['relacionamentos']['collections']['addresses']['conventions'])->toHaveKey('cadastro_por_cnpj')
        ->and($schema['relacionamentos']['payload_examples'])->toHaveKey('create_por_cnpj_com_endereco_extra')
        ->and($addressTypes)->toContain('Principal', 'Cobrança')
        ->and($typeField['enum_values'] ?? [])->toHaveKey('Cobrança')
        ->and($tqlKeys)->toContain('endereco_city', 'endereco_state', 'status')
        ->and(collect($schema['tools'])->pluck('tool'))->toContain('QueryPartnersTool', 'GetPartnerSchemaTool');
});

test('get_partner_schema tool retorna schema completo ou por seção', function () {
    actingAsTenantUser();

    $tool = new GetPartnerSchemaTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerAgentSchema::class),
    );

    $all = json_decode($tool->handle(new Request([])), true);
    $consulta = json_decode($tool->handle(new Request(['section' => 'consulta'])), true);
    $identificacao = json_decode($tool->handle(new Request(['section' => 'identificacao'])), true);
    $relacionamentos = json_decode($tool->handle(new Request(['section' => 'relacionamentos'])), true);

    expect($all['section'])->toBe('all')
        ->and($all['schema'])->toHaveKeys(['cadastro', 'relacionamentos', 'fluxo_operacional', 'consulta', 'tools', 'rules', 'identificacao_parceiro', 'confirmacao_ui'])
        ->and(collect($all['schema']['consulta']['tql_fields'])->pluck('key'))->toContain('endereco_city')
        ->and($consulta['section'])->toBe('consulta')
        ->and($consulta['schema'])->toHaveKey('consulta')
        ->and($consulta['schema'])->not->toHaveKey('cadastro')
        ->and($relacionamentos['section'])->toBe('relacionamentos')
        ->and($relacionamentos['schema']['relacionamentos']['collections']['addresses'])->toHaveKey('address_types')
        ->and($identificacao['section'])->toBe('identificacao')
        ->and($identificacao['schema']['identificacao_parceiro'])->toHaveKey('memoria_conversacao');
});

test('create partner tool recusa confirmação quando documento já existe', function () {
    actingAsTenantUser();

    $existing = Partner::query()->firstOrCreate(
        ['document' => '01025714000117'],
        [
            'type' => 'pj',
            'name' => 'Duplicata IA Test',
            'legal_name' => 'Duplicata IA Test LTDA',
            'is_client' => true,
            'status' => 'active',
        ],
    );

    $tool = new CreatePartnerTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerPayloadValidator::class),
        app(PartnerLookupResolver::class),
        app(PartnerService::class),
    );

    $request = new Request([
        'payload' => [
            'type' => 'pj',
            'name' => 'Outro Nome',
            'legal_name' => 'Outro Nome LTDA',
            'document' => '01025714000117',
            'is_client' => true,
            'status' => 'active',
        ],
    ]);

    expect($tool->shouldRequestApproval($request))->toBeNull();

    $result = json_decode($tool->handle($request), true);

    expect($result['error'])->toBe('Já existe parceiro com este documento.')
        ->and($result['existing_partner_id'])->toBe($existing->id);
});

test('create partner tool exige permissão', function () {
    $user = User::factory()->create();
    tenancy()->initialize(Tenant::query()->find('demo'));
    test()->actingAs($user);
    $user->syncRoles([]);

    $tool = new CreatePartnerTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerPayloadValidator::class),
        app(PartnerLookupResolver::class),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([
        'payload' => [
            'type' => 'pj',
            'name' => 'Sem Permissão',
            'legal_name' => 'Sem Permissão',
            'is_client' => true,
            'status' => 'active',
        ],
    ])), true);

    expect($result['error'] ?? '')->toContain('Sem permissão');
});

test('partner insights retorna contagens reais', function () {
    actingAsTenantUser();

    $partner = Partner::query()->first();
    expect($partner)->not->toBeNull();

    $insights = app(PartnerInsightService::class)->forPartner($partner);

    expect($insights)->toHaveKeys(['commercial_documents', 'financial_titles', 'fiscal_documents'])
        ->and($insights['partner_id'])->toBe($partner->id);
});

test('ai chat registry lista tools de parceiros', function () {
    $registry = app(AiChatService::class)->registry();
    $names = collect($registry)->pluck('name');

    expect($names)->toContain('get_partner_schema', 'lookup_partners', 'query_partners', 'create_partner', 'get_partner_insights', 'propose_list_filter');
});

test('transcribe endpoint retorna texto fake', function () {
    actingAsTenantUser();

    Transcription::fake(['Cadastrar cliente ACME']);

    $disk = Storage::disk(config('filesystems.uploads_disk'));
    $before = $disk->allFiles('ai-transcriptions');
    $file = UploadedFile::fake()->create('audio.webm', 100, 'audio/webm');

    $response = $this->postJson(route('ai.chat.transcribe'), ['audio' => $file]);

    $response->assertOk();
    expect($response->json('text'))->toBe('Cadastrar cliente ACME');
    expect($disk->allFiles('ai-transcriptions'))->toBe($before);
});

test('partner copilot agent expõe tools esperadas', function () {
    actingAsTenantUser();
    $user = auth()->user();

    $agent = PartnerCopilotAgent::make(
        user: $user,
        context: new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        catalog: app(PartnerFieldCatalog::class),
    );

    $toolNames = collect($agent->tools())->map(fn ($tool) => class_basename($tool))->all();

    expect($toolNames)->toContain(
        'GetPartnerSchemaTool',
        'LookupCnpjTool',
        'QueryPartnersTool',
        'CreatePartnerTool',
        'GetPartnerInsightsTool',
        'ProposeListFilterTool',
    );
});

test('lookup partners encontra por nome', function () {
    actingAsTenantUser();

    $partner = Partner::query()->first();
    $tool = new LookupPartnersTool(new AiAssistantContext);
    $result = json_decode($tool->handle(new Request(['search' => $partner->name])), true);

    expect($result['count'])->toBeGreaterThan(0);
});

test('lookup partners encontra por cnpj formatado ou digitos', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'name' => 'Lookup Digits Test LTDA',
        'legal_name' => 'Lookup Digits Test LTDA',
        'document' => '27.941.003/0001-86',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $tool = new LookupPartnersTool(new AiAssistantContext);

    $byDigits = json_decode($tool->handle(new Request(['search' => '27941003000186'])), true);
    $byFormatted = json_decode($tool->handle(new Request(['search' => '27.941.003/0001-86'])), true);

    expect($byDigits['count'])->toBe(1)
        ->and($byDigits['partners'][0]['id'])->toBe($partner->id)
        ->and($byFormatted['count'])->toBe(1)
        ->and($byFormatted['partners'][0]['id'])->toBe($partner->id);
});

test('conversation entity store lembra partner unico do lookup', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'name' => 'Entity Lookup Test LTDA',
        'legal_name' => 'Entity Lookup Test LTDA',
        'document' => '66555777000199',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $conversation = AiConversation::query()->create([
        'user_id' => auth()->id(),
        'title' => 'Test',
        'context_key' => 'partners.clients',
        'context' => [],
        'status' => 'active',
    ]);

    app(ConversationEntityStore::class)->rememberPartnerFromLookup($conversation, [
        'count' => 1,
        'partners' => [[
            'id' => $partner->id,
            'name' => $partner->name,
            'document' => $partner->document,
        ]],
    ]);

    $stored = $conversation->fresh()->context['entities']['partner'] ?? null;

    expect($stored['id'])->toBe($partner->id);
});

test('confirm pending approval executa create partner diretamente', function () {
    actingAsTenantUser();

    $context = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);
    $service = app(AiChatService::class);
    $user = auth()->user();
    $conversation = $service->findOrCreateConversation($user, $context);

    $document = '99888777000100';

    $conversation->update([
        'context' => $context->toArray(),
        'pending_approvals' => [[
            'id' => 'tool-call-test-1',
            'tool' => 'CreatePartnerTool',
            'arguments' => [
                'payload' => [
                    'type' => 'pj',
                    'name' => 'Empresa Confirm Teste',
                    'legal_name' => 'Empresa Confirm Teste LTDA',
                    'document' => $document,
                    'is_client' => true,
                    'status' => 'active',
                ],
                'field_sources' => ['legal_name' => 'receitaws'],
            ],
        ]],
    ]);

    $result = $service->confirmPendingApprovals($conversation->fresh(), $user, $context);

    expect($result['conversation']->pending_approvals)->toBeNull()
        ->and(Partner::query()->where('document_digits', $document)->exists())->toBeTrue();
});

test('payload preview resolve labels de origem e endereço', function () {
    actingAsTenantUser();

    $origin = PartnerOrigin::query()->create(['name' => 'Feira Preview', 'active' => true]);

    $rows = app(PartnerPayloadValidator::class)->previewRows([
        'partner_origin_id' => $origin->id,
        'addresses' => [[
            'street' => 'Rua A',
            'number' => '10',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01310100',
        ]],
    ], PartnerRoleKind::Client);

    $labels = collect($rows)->pluck('label');
    $originRow = collect($rows)->firstWhere('label', 'Origem / canal');
    $addressRow = collect($rows)->firstWhere('label', 'Endereços');

    expect($labels)->toContain('Origem / canal', 'Endereços')
        ->and($originRow['value'])->toBe('Feira Preview')
        ->and($addressRow['value'])->toContain('Rua A')
        ->and($addressRow['value'])->toContain('01310-100');
});

test('payload preview formata limite de crédito e endereço de cobrança', function () {
    actingAsTenantUser();

    $rows = app(PartnerPayloadValidator::class)->previewRows([
        'type' => 'pj',
        'credit_limit' => 15000,
        'document' => '01025714000117',
        'phone' => '11999990000',
        'contacts' => [[
            'name' => 'Contato Teste',
            'phone' => '11988887777',
        ]],
        'addresses' => [[
            'type' => 'billing',
            'street' => 'Rua das Flores',
            'number' => '111',
            'city' => 'Santo André',
            'state' => 'SP',
            'zip_code' => '09195110',
        ]],
    ], PartnerRoleKind::Client);

    $creditRow = collect($rows)->firstWhere('label', 'Limite de crédito');
    $documentRow = collect($rows)->firstWhere('label', 'CPF/CNPJ');
    $phoneRow = collect($rows)->firstWhere('label', 'Telefone');
    $contactsRow = collect($rows)->firstWhere('label', 'Contatos');
    $addressRow = collect($rows)->firstWhere('label', 'Endereços');

    expect($creditRow['value'])->toBe('R$ 15.000,00')
        ->and($documentRow['value'])->toBe('01.025.714/0001-17')
        ->and($phoneRow['value'])->toBe('(11) 99999-0000')
        ->and($contactsRow['value'])->toContain('(11) 98888-7777')
        ->and($addressRow['value'])->toContain('Cobrança')
        ->and($addressRow['value'])->toContain('Rua das Flores')
        ->and($addressRow['value'])->toContain('nº 111')
        ->and($addressRow['value'])->toContain('09195-110')
        ->and($addressRow['value'])->not->toContain('{');
});

test('applyRoleDefaults não quebra sem trade_name', function () {
    actingAsTenantUser();

    $payload = app(PartnerPayloadValidator::class)->applyRoleDefaults([
        'legal_name' => 'Empresa Sem Fantasia LTDA',
    ], PartnerRoleKind::Client);

    expect($payload['name'])->toBe('Empresa Sem Fantasia LTDA');
});

test('lista conversas filtradas por context_key', function () {
    actingAsTenantUser();

    $user = auth()->user();
    $service = app(AiChatService::class);
    $clientsContext = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);
    $globalContext = new AiAssistantContext;

    $clientConversation = $service->createConversation($user, $clientsContext);
    $clientConversation->update(['title' => 'Conversa clientes']);

    $globalConversation = $service->createConversation($user, $globalContext);
    $globalConversation->update(['title' => 'Conversa global']);

    $response = $this->getJson(route('ai.chat.conversations.index', [
        'context' => $clientsContext->toArray(),
    ]));

    $response->assertOk();
    $ids = collect($response->json('conversations'))->pluck('id');

    expect($ids)->toContain($clientConversation->id)
        ->and($ids)->not->toContain($globalConversation->id);
});

test('resumo de conversa Gia usa a primeira mensagem do usuário', function () {
    actingAsTenantUser();

    $conversation = AiConversation::query()->create([
        'user_id' => auth()->id(),
        'title' => 'Gia',
        'context_key' => 'global',
        'status' => 'active',
    ]);

    $conversation->messages()->create([
        'role' => 'assistant',
        'content' => 'Olá, eu sou a Gia.',
    ]);
    $conversation->messages()->create([
        'role' => 'user',
        'content' => 'Me mostre o faturamento do mês',
    ]);

    $summary = app(AiChatService::class)->serializeConversationSummary($conversation->fresh('firstUserMessage'));

    expect($summary['title'])->toBe('Me mostre o faturamento do mês');
});

test('criar nova conversa arquiva a anterior do mesmo contexto', function () {
    actingAsTenantUser();

    $user = auth()->user();
    $service = app(AiChatService::class);
    $context = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);

    $first = $service->createConversation($user, $context);
    $second = $service->createConversation($user, $context);

    expect($first->fresh()->status)->toBe('archived')
        ->and($second->status)->toBe('active');
});

test('carrega conversa com mensagens via endpoint show', function () {
    actingAsTenantUser();

    $user = auth()->user();
    $service = app(AiChatService::class);
    $context = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);
    $conversation = $service->createConversation($user, $context);

    $service->addMessage($conversation, 'user', 'Olá assistente');
    $service->addMessage($conversation, 'assistant', 'Como posso ajudar?');

    $response = $this->getJson(route('ai.chat.conversations.show', $conversation->id));

    $response->assertOk()
        ->assertJsonPath('conversation.id', $conversation->id)
        ->assertJsonCount(2, 'conversation.messages');
});

test('show conversation nega acesso de outro usuário', function () {
    actingAsTenantUser();

    $owner = auth()->user();
    $other = User::factory()->create();
    $other->assignRole('admin');

    $conversation = app(AiChatService::class)->createConversation(
        $owner,
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
    );

    $this->actingAs($other)
        ->getJson(route('ai.chat.conversations.show', $conversation->id))
        ->assertForbidden();
});

test('update partner exige uuid em partner_id', function () {
    actingAsTenantUser();

    $tool = new UpdatePartnerTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerPayloadValidator::class),
        app(PartnerLookupResolver::class),
        app(PartnerPartialUpdateMerger::class),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([
        'partner_id' => 'Aconfisy',
        'payload' => ['credit_limit' => 15000],
    ])), true);

    expect($result)->toHaveKey('error')
        ->and($result['error'])->toBe('Parceiro não encontrado.');
});

test('confirm pending approval executa update partner com uuid', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'name' => 'ConfirmFlow Update UUID LTDA',
        'legal_name' => 'ConfirmFlow Update UUID LTDA',
        'document' => '41025714000131',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $context = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);
    $service = app(AiChatService::class);
    $user = auth()->user();
    $conversation = $service->findOrCreateConversation($user, $context);

    $conversation->update([
        'context' => $context->toArray(),
        'pending_approvals' => [[
            'id' => 'tool-call-update-1',
            'tool' => 'UpdatePartnerTool',
            'arguments' => [
                'partner_id' => $partner->id,
                'payload' => ['credit_limit' => 15000],
            ],
        ]],
    ]);

    $result = $service->confirmPendingApprovals($conversation->fresh(), $user, $context);

    expect($result['conversation']->pending_approvals)->toBeNull()
        ->and((float) $partner->fresh()->credit_limit)->toBe(15000.0);
});

test('confirm update persiste entidade partner na conversa', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'name' => 'Entity Store Test LTDA',
        'legal_name' => 'Entity Store Test LTDA',
        'document' => '77666777000114',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $context = new AiAssistantContext(partnerRole: PartnerRoleKind::Client);
    $service = app(AiChatService::class);
    $user = auth()->user();
    $conversation = $service->findOrCreateConversation($user, $context);

    $conversation->update([
        'context' => $context->toArray(),
        'pending_approvals' => [[
            'id' => 'tool-call-entity-1',
            'tool' => 'UpdatePartnerTool',
            'arguments' => [
                'partner_id' => $partner->id,
                'payload' => ['credit_limit' => 12000],
            ],
        ]],
    ]);

    $service->confirmPendingApprovals($conversation->fresh(), $user, $context);

    $stored = $conversation->fresh()->context['entities']['partner'] ?? null;

    expect($stored)->not->toBeNull()
        ->and($stored['id'])->toBe($partner->id)
        ->and($stored['name'])->toBe('Entity Store Test LTDA');
});

test('confirm update usa entities partner quando partner_id ausente', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'name' => 'Entity Fallback Test LTDA',
        'legal_name' => 'Entity Fallback Test LTDA',
        'document' => '66555777000120',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $context = new AiAssistantContext(
        partnerRole: PartnerRoleKind::Client,
        context: [
            'entities' => [
                'partner' => [
                    'id' => $partner->id,
                    'name' => $partner->name,
                    'document' => $partner->document,
                ],
            ],
        ],
    );

    $service = app(AiChatService::class);
    $user = auth()->user();
    $conversation = $service->findOrCreateConversation($user, $context);

    $conversation->update([
        'context' => $context->toArray(),
        'pending_approvals' => [[
            'id' => 'tool-call-entity-2',
            'tool' => 'UpdatePartnerTool',
            'arguments' => [
                'payload' => ['credit_limit' => 18000],
            ],
        ]],
    ]);

    $service->confirmPendingApprovals($conversation->fresh(), $user, $context);

    expect((float) $partner->fresh()->credit_limit)->toBe(18000.0);
});

test('update partner mescla endereço de cobrança via cep', function () {
    actingAsTenantUser();

    IntegrationCache::repository()->forget('viacep:87654321');

    Http::fake([
        'viacep.com.br/*' => Http::response([
            'logradouro' => 'Rua Teste CEP',
            'bairro' => 'Centro',
            'localidade' => 'Santo André',
            'uf' => 'SP',
            'ibge' => '3547809',
        ]),
    ]);

    $partner = Partner::query()->create([
        'name' => 'Merge Address Test LTDA',
        'legal_name' => 'Merge Address Test LTDA',
        'document' => '55666777000181',
        'is_client' => true,
        'status' => 'active',
        'type' => 'pj',
    ]);

    $partner->addresses()->create([
        'type' => 'Principal',
        'street' => 'Rua Antiga',
        'number' => '1',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01310100',
        'country' => 'BR',
        'is_primary' => true,
    ]);

    $tool = new UpdatePartnerTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Client),
        app(PartnerPayloadValidator::class),
        app(PartnerLookupResolver::class),
        app(PartnerPartialUpdateMerger::class),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([
        'partner_id' => $partner->id,
        'payload' => [
            'addresses' => [[
                'type' => 'billing',
                'zip_code' => '87654321',
                'number' => '111',
            ]],
        ],
    ])), true);

    $partner->load('addresses');

    expect($result['success'])->toBeTrue()
        ->and($result['applied']['addresses'])->toHaveCount(2)
        ->and(collect($partner->addresses)->firstWhere('type', 'Cobrança'))->not->toBeNull()
        ->and(collect($partner->addresses)->firstWhere('type', 'Cobrança')->number)->toBe('111')
        ->and(collect($partner->addresses)->firstWhere('type', 'Principal'))->not->toBeNull();
});

test('partner payload validator normaliza campos mascarados', function () {
    actingAsTenantUser();

    $result = app(PartnerPayloadValidator::class)->validate([
        'type' => 'pj',
        'name' => 'Empresa Máscara IA',
        'legal_name' => 'Empresa Máscara IA LTDA',
        'document' => '12.345.678/0001-95',
        'phone' => '(11) 99999-0000',
        'is_client' => true,
        'status' => 'active',
        'addresses' => [[
            'type' => 'billing',
            'zip_code' => '09195-110',
            'street' => 'Rua Tupinambás',
            'number' => '111',
            'city' => 'Santo André',
            'state' => 'sp',
        ]],
    ], PartnerRoleKind::Client);

    expect($result['valid'])->toBeTrue()
        ->and($result['payload']['document'])->toBe('12.345.678/0001-95')
        ->and($result['payload']['phone'])->toBe('(11) 99999-0000')
        ->and($result['payload']['addresses'][0]['zip_code'])->toBe('09195-110')
        ->and($result['payload']['addresses'][0]['state'])->toBe('SP');
});

test('create partner tool detecta duplicata com document_digits ausente', function () {
    actingAsTenantUser();

    $document = '27941003000186';

    Partner::query()->where('document_digits', $document)->delete();

    $existing = Partner::query()->create([
        'type' => 'pj',
        'name' => 'KARINA FRANCISLEINE BIAZON',
        'legal_name' => 'KARINA FRANCISLEINE BIAZON',
        'document' => '27.941.003/0001-86',
        'is_client' => true,
        'status' => 'active',
    ]);
    $existing->updateQuietly(['document_digits' => null]);

    $tool = new CreatePartnerTool(
        new AiAssistantContext,
        app(PartnerPayloadValidator::class),
        app(PartnerLookupResolver::class),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([
        'payload' => [
            'legal_name' => 'KARINA FRANCISLEINE BIAZON',
            'trade_name' => 'JC Sistemas',
            'document' => $document,
            'email' => 'kabiazon@hotmail.com',
            'phone' => '(14) 3848-3159',
            'is_client' => true,
            'status' => 'active',
        ],
    ])), true);

    expect($result['error'])->toBe('Já existe parceiro com este documento.')
        ->and($result['existing_partner_id'])->toBe($existing->id);
});

test('lookup partners encontra parceiro por cnpj formatado mesmo sem document_digits', function () {
    actingAsTenantUser();

    $document = '27941003000186';

    Partner::query()->where('document_digits', $document)->delete();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'KARINA FRANCISLEINE BIAZON',
        'legal_name' => 'KARINA FRANCISLEINE BIAZON',
        'document' => '27.941.003/0001-86',
        'is_client' => true,
        'status' => 'active',
    ]);
    $partner->updateQuietly(['document_digits' => null]);

    $result = json_decode((new LookupPartnersTool(new AiAssistantContext))->handle(new Request([
        'search' => $document,
    ])), true);

    expect($result['count'])->toBe(1)
        ->and($result['partners'][0]['id'])->toBe($partner->id);
});

test('confirm pending create restaura parceiro soft deleted com mesmo documento', function () {
    actingAsTenantUser();

    $document = '27941003000186';
    $context = new AiAssistantContext;
    $service = app(AiChatService::class);
    $user = auth()->user();
    $conversation = $service->findOrCreateConversation($user, $context);

    Partner::query()->where('document_digits', $document)->delete();

    $deleted = Partner::query()->create([
        'type' => 'pj',
        'name' => 'KARINA FRANCISLEINE BIAZON',
        'legal_name' => 'KARINA FRANCISLEINE BIAZON',
        'trade_name' => 'JC Sistemas',
        'document' => '27.941.003/0001-86',
        'email' => 'kabiazon@hotmail.com',
        'phone' => '(14) 3848-3159',
        'is_client' => true,
        'status' => 'active',
    ]);
    $deleted->delete();

    $conversation->update([
        'context' => $context->toArray(),
        'pending_approvals' => [[
            'id' => 'tool-call-restore-1',
            'tool' => 'CreatePartnerTool',
            'arguments' => [
                'payload' => [
                    'type' => 'pj',
                    'name' => 'KARINA FRANCISLEINE BIAZON',
                    'legal_name' => 'KARINA FRANCISLEINE BIAZON',
                    'trade_name' => 'JC Sistemas Atualizado',
                    'document' => $document,
                    'email' => 'kabiazon@hotmail.com',
                    'phone' => '(14) 3848-3159',
                    'is_client' => true,
                    'status' => 'active',
                ],
            ],
        ]],
    ]);

    $result = $service->confirmPendingApprovals($conversation->fresh(), $user, $context);

    $restored = Partner::query()->find($deleted->id);

    expect($result['conversation']->pending_approvals)->toBeNull()
        ->and($restored)->not->toBeNull()
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->trade_name)->toBe('JC Sistemas Atualizado')
        ->and(Partner::query()->where('document_digits', $document)->count())->toBe(1);
});

function rankingPurchase(Partner $supplier, float $total, string $issueDate = '2031-03-10', string $status = 'approved'): void
{
    $document = CommercialDocument::query()->create([
        'type' => 'purchase_order',
        'status' => $status,
        'issue_date' => $issueDate,
        'total' => $total,
    ]);

    CommercialDocumentParty::query()->create([
        'commercial_document_id' => $document->id,
        'partner_id' => $supplier->id,
        'role' => 'supplier',
    ]);
}

test('query_partners ranqueia fornecedores pela soma das compras, sem cancelados e dentro do período', function () {
    actingAsTenantUser();

    $alpha = Partner::query()->create(['type' => 'pj', 'name' => 'Ranking Alpha', 'status' => 'active', 'is_supplier' => true]);
    $beta = Partner::query()->create(['type' => 'pj', 'name' => 'Ranking Beta', 'status' => 'active', 'is_supplier' => true]);

    rankingPurchase($alpha, 300);
    rankingPurchase($alpha, 200);
    rankingPurchase($beta, 400);
    rankingPurchase($beta, 900, status: 'cancelled');
    rankingPurchase($beta, 5000, issueDate: '2030-12-31');

    $tool = new QueryPartnersTool(
        new AiAssistantContext(partnerRole: PartnerRoleKind::Supplier),
        app(PartnerService::class),
    );

    $result = json_decode($tool->handle(new Request([
        'order_by' => 'purchases_total',
        'issue_date_from' => '2031-01-01',
        'issue_date_to' => '2031-12-31',
    ])), true);

    expect($result['total'])->toBe(2)
        ->and($result['ranking']['document_type'])->toBe('purchase_order')
        ->and(array_column($result['partners'], 'name'))->toBe(['Ranking Alpha', 'Ranking Beta'])
        ->and($result['partners'][0]['ranking_total'])->toEqual(500)
        ->and($result['partners'][0]['ranking_count'])->toBe(2)
        ->and($result['partners'][1]['ranking_total'])->toEqual(400);

    $invalid = json_decode($tool->handle(new Request(['order_by' => 'lucro'])), true);

    expect($invalid['error'])->toContain('order_by inválido');
});
