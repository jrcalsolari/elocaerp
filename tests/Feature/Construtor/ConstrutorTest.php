<?php

use App\Construtor\Api\ApiDocumentationCatalog;
use App\Construtor\Binding\BindingParser;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\ExternalHttpExecutor;
use App\Construtor\Schema\SchemaNormalizer;
use App\Construtor\Validation\ApiSecurityValidator;
use App\Construtor\Validation\PageSchemaPipeline;
use App\Construtor\Validation\SchemaValidator;
use App\Models\ConstrutorConnection;
use App\Models\ConstrutorPage;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Construtor\ConstrutorPublishService;
use App\Services\Construtor\ConstrutorStudioService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config([
        'construtor.default_render_mode' => 'schema',
        'ai.providers.openai.key' => null,
    ]);

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

    if ($admin === null) {
        $admin = User::factory()->create([
            'name' => 'Admin Gestão Hub',
            'email' => 'admin@gestaohub.test',
        ]);
        $admin->assignRole('admin');
    }

    actingAsTenantUser($admin);
});

it('contracts schema passes api validation after normalize', function () {
    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $schema = SchemaNormalizer::normalize(construtorContractsTableSchema());
    $validation = app(PageSchemaPipeline::class)
        ->validate($schema, $admin);

    expect($validation['errors'])->toBeEmpty();
});

it('creates a page and builds contracts expiring screen via agent', function () {
    fakeConstrutorAgent(construtorAgentCreateResponse(
        construtorContractsTableSchema(),
        'Montei a listagem de contratos vencendo.',
    ));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Teste');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Quero uma tela mostrando contratos que vencem nos próximos 30 dias',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true);

    $page->refresh();

    expect($page->schema['layout']['components'])->not->toBeEmpty();
    expect(collect($page->schema['layout']['components'])->pluck('type'))->toContain('table');
});

it('returns impossible when ai is not configured and agent is not faked', function () {
    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Sem IA');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie uma tela de clientes',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', false);
});

it('rejects unknown component types in api security validator', function () {
    $validator = app(ApiSecurityValidator::class);

    $errors = $validator->validate([
        'name' => 'Teste',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'x', 'type' => 'script', 'text' => 'alert(1)'],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('rejects legacy operation references in schema', function () {
    $validator = app(ApiSecurityValidator::class);

    $errors = $validator->validate([
        'name' => 'Teste',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table',
                    'type' => 'table',
                    'dataSource' => ['operation' => 'partners.list'],
                    'columns' => [['field' => 'name', 'label' => 'Nome']],
                ],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('returns validation error when api ref is not an array', function () {
    $validator = app(ApiSecurityValidator::class);

    $errors = $validator->validate([
        'name' => 'Teste',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'filters',
                    'type' => 'filters',
                    'fields' => [
                        ['id' => 'status', 'type' => 'select', 'label' => 'Status', 'bindTo' => 'filters.status', 'api' => '/api/v1/partners/clients'],
                    ],
                ],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('accepts documented api endpoints in schema', function () {
    $validator = app(ApiSecurityValidator::class);

    $errors = $validator->validate([
        'name' => 'Clientes',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'clients-table',
                    'type' => 'table',
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => '/api/v1/partners/clients',
                            'query' => ['per_page' => 15],
                        ],
                    ],
                    'columns' => [['field' => 'name', 'label' => 'Nome']],
                ],
            ],
        ],
    ]);

    expect($errors)->toBeEmpty();
});

it('exposes api v1 endpoints in documentation catalog', function () {
    $catalog = app(ApiDocumentationCatalog::class);
    $endpoints = $catalog->endpoints();

    expect($endpoints)->not->toBeEmpty();
    expect(collect($endpoints)->contains(
        fn (array $endpoint) => $endpoint['method'] === 'GET'
            && str_contains($endpoint['path'], '/api/v1/partners/clients')
    ))->toBeTrue();
});

it('validates schema requires page layout', function () {
    $validator = new SchemaValidator;

    $errors = $validator->validate(['name' => 'Sem layout']);

    expect($errors)->not->toBeEmpty();
});

it('binding parser resolves allowed references only', function () {
    $value = BindingParser::resolve('{{row.customer.name}}', [
        'row' => ['customer' => ['name' => 'Empresa A']],
    ]);

    expect($value)->toBe('Empresa A');
});

it('binding parser rejects disallowed roots', function () {
    expect(fn () => BindingParser::resolve('{{process.env}}', []))
        ->toThrow(InvalidArgumentException::class);
});

it('builds a commercial dashboard with multiple metrics via agent', function () {
    fakeConstrutorAgent(construtorAgentCreateResponse(construtorCommercialDashboardSchema()));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Painel');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie um painel comercial com 4 indicadores em grid 2x2: locações ativas, orçamentos pendentes, valor total em locações e clientes ativos, com filtros e tabela de contratos vencendo em 60 dias',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $page->refresh();
    $types = collect($page->schema['layout']['components'])->pluck('type');

    expect($types)->toContain('grid');
    expect(
        collect($page->schema['layout']['components'])
            ->firstWhere('type', 'grid')['components'] ?? []
    )->toHaveCount(4);
});

it('builds a client registration form via agent', function () {
    fakeConstrutorAgent(construtorAgentCreateResponse(construtorClientRegistrationSchema()));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Cadastro');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie uma tela de cadastro de clientes com formulário para nome, e-mail, telefone e CPF, botão salvar e listagem dos clientes recentes',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $page->refresh();
    $types = collect($page->schema['layout']['components'])->pluck('type');

    expect($types)->toContain('form');
    expect($types)->toContain('table');
});

it('patches page heading title via agent', function () {
    $headingPatch = construtorAgentPatchResponse([
        'operations' => [
            [
                'action' => 'update',
                'id' => 'page-heading',
                'changes' => ['text' => 'Dashboard Comercial Executivo'],
            ],
        ],
    ]);

    fakeConstrutorAgent(
        construtorAgentCreateResponse(construtorCommercialDashboardSchema()),
        $headingPatch,
        $headingPatch,
    );

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Painel');

    $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie um painel comercial com indicadores e tabela de contratos',
    ])->assertOk();

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Altere o título principal para "Dashboard Comercial Executivo"',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $page->refresh();
    $heading = collect($page->schema['layout']['components'])->firstWhere('id', 'page-heading');

    expect($heading['text'] ?? null)->toBe('Dashboard Comercial Executivo');
});

it('patches layout for mobile with single column forms via agent', function () {
    $mobilePatch = construtorAgentPatchResponse(
        [
            'operations' => [
                [
                    'action' => 'update',
                    'id' => 'client-form',
                    'changes' => ['columns' => 1],
                ],
            ],
        ],
        'Ajustei formulários, filtros e grids para uma coluna no mobile.',
    );

    fakeConstrutorAgent(
        construtorAgentCreateResponse(construtorClientRegistrationSchema()),
        $mobilePatch,
        $mobilePatch,
    );

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Cadastro');

    $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie uma tela de cadastro de clientes com formulário e listagem',
    ])->assertOk();

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Deixe a tela responsiva para mobile, um campo por linha no celular',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true)
        ->assertJsonPath('assistantMessage', 'Ajustei formulários, filtros e grids para uma coluna no mobile.');

    $page->refresh();
    $form = collect($page->schema['layout']['components'])->firstWhere('type', 'form');

    expect($form['columns'] ?? null)->toBe(1);
});

it('creates partners via api v1 from published page schema', function () {
    $user = User::query()->where('email', 'admin@gestaohub.test')->first();
    $token = $user->createSanctumToken('construtor-test', ['*']);

    $response = $this->withToken($token->plainTextToken)->postJson('/api/v1/partners/clients', [
        'type' => 'pf',
        'name' => 'Cliente API Teste',
        'trade_name' => 'Fantasia API',
        'document' => '52998224725',
        'email' => 'api@teste.com',
    ]);

    $response->assertCreated();

    tenancy()->initialize(Tenant::find('demo'));

    $partner = Partner::query()->where('name', 'Cliente API Teste')->first();

    expect($partner)->not->toBeNull();
    expect($partner->trade_name)->toBe('Fantasia API');

    tenancy()->end();
});

it('publishes a valid page with api schema', function () {
    $user = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = ConstrutorPage::query()->create([
        'name' => 'Contratos críticos',
        'slug' => 'contratos-criticos-test',
        'icon' => 'table',
        'schema' => [
            'name' => 'Contratos críticos',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => [
                    [
                        'id' => 'contracts-table',
                        'type' => 'table',
                        'dataSource' => [
                            'api' => [
                                'method' => 'GET',
                                'path' => '/api/v1/commercial-documents',
                                'query' => ['per_page' => 15],
                            ],
                        ],
                        'columns' => [
                            ['field' => 'number', 'label' => 'Contrato'],
                        ],
                    ],
                ],
            ],
        ],
        'status' => 'draft',
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);

    app(ConstrutorPublishService::class)->publish($page, $user, [
        'name' => 'Contratos críticos',
        'menu_section' => 'Relatórios',
        'menu_label' => 'Contratos críticos',
        'required_permissions' => ['construtor.use'],
    ]);

    $this->get(route('construtor.pages.show', $page->fresh()->slug))
        ->assertOk();
});

it('rejects external url ssrf targets', function () {
    expect(fn () => app(ExternalHttpExecutor::class)->execute(
        OperationDefinition::external(
            operation: 'external.test.list',
            connectionId: 'test',
            name: 'list',
            description: 'test',
            method: 'GET',
            path: '/',
            permission: 'construtor.connections.manage',
            filters: [],
            responseFields: [],
        ),
        new ConstrutorConnection([
            'base_url' => 'http://127.0.0.1',
            'allowed_operations' => [['name' => 'list', 'method' => 'GET', 'path' => '/']],
            'auth_type' => 'bearer',
            'credentials' => ['token' => 'x'],
        ]),
    ))->toThrow(InvalidArgumentException::class);
});

it('allows page creator to delete their page', function () {
    $user = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($user, 'Para excluir');

    $this->delete(route('construtor.pages.destroy', $page))
        ->assertRedirect(route('construtor.index'));

    expect(ConstrutorPage::query()->find($page->id))->toBeNull();
    expect(ConstrutorPage::withTrashed()->find($page->id))->not->toBeNull();
});

it('blocks page delete for other users without manage permission', function () {
    $owner = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($owner, 'Protegida');

    $other = User::factory()->create();
    $role = Role::findOrCreate('construtor-only');
    $role->syncPermissions(['construtor.use']);
    $other->assignRole($role);

    actingAsTenantUser($other);

    $this->delete(route('construtor.pages.destroy', $page))->assertForbidden();

    expect(ConstrutorPage::query()->find($page->id))->not->toBeNull();
});

it('allows manager to delete another users page', function () {
    $owner = User::factory()->create();
    $ownerRole = Role::findOrCreate('construtor-only');
    $ownerRole->syncPermissions(['construtor.use']);
    $owner->assignRole($ownerRole);

    $page = app(ConstrutorStudioService::class)->createPage($owner, 'Alheia');

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    actingAsTenantUser($admin);

    $this->delete(route('construtor.pages.destroy', $page))
        ->assertRedirect(route('construtor.index'));

    expect(ConstrutorPage::query()->find($page->id))->toBeNull();
});

it('removes published page from menu after delete', function () {
    $user = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($user, 'Menu test');

    app(ConstrutorPublishService::class)->publish($page, $user, [
        'name' => 'Menu test',
        'menu_section' => 'Relatórios',
        'menu_label' => 'Menu test',
        'required_permissions' => ['construtor.use'],
    ]);

    $this->delete(route('construtor.pages.destroy', $page->fresh()))
        ->assertRedirect(route('construtor.index'));

    $this->get(route('construtor.pages.show', $page->slug))->assertNotFound();
});

it('agent reorganiza cadastro de clientes com filtros, botão e formulário oculto', function () {
    fakeConstrutorAgent(construtorAgentCreateResponse(construtorClientListLayoutSchema()));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Clientes');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'remove os cards de cima e coloca os filtros por primeiro, esconde o formulario, cria um botao novo cliente',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $page->refresh();
    $components = $page->schema['layout']['components'];
    $types = collect($components)->pluck('type');

    expect($types)->not->toContain('metric');
    expect($types[0])->toBe('heading');
    expect($types->filter(fn ($type) => $type === 'filters')->count())->toBe(1);
    expect($types->search('button'))->toBeLessThan($types->search('form'));
    expect(collect($components)->firstWhere('id', 'client-form')['visibleWhen']['ui'])->toBe('showClientForm');
});

it('returns applied false when agent create leaves empty layout', function () {
    fakeConstrutorAgent(construtorAgentCreateResponse([
        'name' => 'Vazia',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [],
        ],
    ], 'Criei a tela.'));

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Teste vazio');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie uma listagem de leads',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', false);

    $page->refresh();
    expect($page->schema['layout']['components'])->toBeEmpty();
});

it('returns applied false when agent patch does not change schema', function () {
    fakeConstrutorAgent(
        construtorAgentCreateResponse(construtorContractsTableSchema()),
        construtorAgentPatchResponse(['operations' => []], 'Atualizei.'),
    );

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Contratos');

    $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Crie listagem de contratos',
    ])->assertOk()->assertJsonPath('applied', true);

    $before = $page->fresh()->schema;

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Adiciona uma métrica no topo',
    ]);

    $response->assertOk()->assertJsonPath('applied', false);
    expect($page->fresh()->schema)->toBe($before);
});

it('uses safe assistant message when agent marks impossible with success wording', function () {
    fakeConstrutorAgent([
        'assistantMessage' => 'Pronto. Atualizei a tela conforme solicitado.',
        'mode' => 'explain',
        'impossible' => true,
        'impossibleReason' => null,
        'schemaJson' => null,
        'patchJson' => null,
    ]);

    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'WhatsApp');

    $response = $this->postJson(route('construtor.studio.chat', $page), [
        'message' => 'Integrar WhatsApp Business API',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', false)
        ->assertJsonPath('assistantMessage', 'Ainda não consigo criar essa tela com os dados disponíveis no ERP hoje.');
});

it('requires a name to create a page', function () {
    $before = ConstrutorPage::query()->count();

    $this->from(route('construtor.index'))
        ->post(route('construtor.pages.create'), [])
        ->assertSessionHasErrors('name');

    expect(ConstrutorPage::query()->count())->toBe($before);
});

it('creates a page and opens studio in list overlay', function () {
    $response = $this->post(route('construtor.pages.create'), [
        'name' => 'Painel financeiro',
    ]);

    $page = ConstrutorPage::query()->where('name', 'Painel financeiro')->first();

    expect($page)->not->toBeNull();

    $response->assertRedirect(route('construtor.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'studio',
            'recordId' => $page->id,
            'data' => [],
        ]);
});

it('saves an updated page name from the studio', function () {
    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Nome original');

    $this->from(route('construtor.index'))
        ->post(route('construtor.studio.save', $page), [
            'name' => 'Nome atualizado',
            'description' => 'Descrição opcional',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Tela salva.');

    $page->refresh();

    expect($page->name)->toBe('Nome atualizado')
        ->and($page->description)->toBe('Descrição opcional')
        ->and($page->schema['name'] ?? null)->toBe('Nome atualizado');
});

it('returns create modal props on construtor index', function () {
    $this->get(route('construtor.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->component('Construtor/Index')
            ->where('modalProps.record', null));
});

it('returns studio modal props on construtor index', function () {
    $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    $page = app(ConstrutorStudioService::class)->createPage($admin, 'Modal test');

    $this->get(route('construtor.index', ['_modal' => 'studio', '_record' => $page->id]))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->component('Construtor/Index')
            ->has('modalProps.page')
            ->where('modalProps.page.id', $page->id)
            ->has('modalProps.messages')
            ->has('modalProps.menuSections'));
});

it('lists construtor connections inside the construtor index overlay', function () {
    $this->get(route('construtor.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Construtor/Index')
            ->has('suggestions')
            ->has('modalProps')
            ->where('connections', null));

    $this->get(route('construtor.connections.index'))
        ->assertRedirect(route('construtor.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'connections',
            'recordId' => null,
            'data' => [],
        ]);

    $this->get(route('construtor.index', ['_modal' => 'connections']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Construtor/Index')
            ->where('connections.total', 0)
            ->has('connectionFilters')
            ->where('modalProps.record', null));
});

it('stores and deletes an construtor connection from the construtor overlay', function () {
    $this->from(route('construtor.index'))
        ->post(route('construtor.connections.store'), [
            'name' => 'API de frota',
            'description' => 'Somente cadastro — sem teste de integração',
            'base_url' => 'https://api.exemplo.com',
            'auth_type' => 'bearer',
            'token' => 'segredo',
            'timeout_seconds' => 15,
            'allowed_operations' => [
                ['name' => 'list', 'method' => 'GET', 'path' => '/', 'description' => 'Listagem'],
            ],
        ])
        ->assertRedirect(route('construtor.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'connections',
            'recordId' => null,
            'data' => [],
        ])
        ->assertSessionHas('success', 'Conexão cadastrada.');

    $connection = ConstrutorConnection::query()->where('name', 'API de frota')->first();

    expect($connection)->not->toBeNull();

    $this->get(route('construtor.index', ['_modal' => 'connections']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Construtor/Index')
            ->where('connections.total', 1)
            ->where('connections.data.0.name', 'API de frota'));

    $this->delete(route('construtor.connections.destroy', $connection))
        ->assertRedirect(route('construtor.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'connections',
            'recordId' => null,
            'data' => [],
        ])
        ->assertSessionHas('success', 'Conexão removida.');

    expect(ConstrutorConnection::query()->find($connection->id))->toBeNull();
});
