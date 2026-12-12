<?php

use App\Enums\PartnerType;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagem de clientes filtra apenas parceiros com is_client', function () {
    actingAsTenantUser();

    $response = $this->get(route('partners.clients.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Partners/RoleIndex')
        ->where('partnerRole.kind', 'clients')
        ->has('partners.data')
        ->has('partnerFormProps.requiredFieldMeta')
        ->where('partnerFormProps.requiredFieldEntity', 'partner')
    );

    $names = collect($response->original->getData()['page']['props']['partners']['data'])->pluck('name');

    expect($names)->toContain('Silva Locações Ltda')
        ->and($names)->not->toContain('João Transportes');
});

test('criar cliente via rota dedicada define is_client', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'name' => 'Cliente Role Teste',
        'email' => 'cliente-role@test.com',
        'document' => '11222333000181',
        'is_client' => false,
    ]);

    $response->assertRedirect(route('partners.clients.index'));

    withTenant(function () {
        $partner = Partner::query()->where('email', 'cliente-role@test.com')->first();
        expect($partner)->not->toBeNull()
            ->and($partner->is_client)->toBeTrue()
            ->and($partner->is_supplier)->toBeFalse();
    });
});

test('criar cliente aceita papel adicional de fornecedor', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'name' => 'Cliente Também Fornecedor',
        'legal_name' => 'Cliente Também Fornecedor LTDA',
        'email' => 'cliente-fornecedor@test.com',
        'document' => '19131243000197',
        'is_supplier' => true,
    ]);

    $response->assertRedirect(route('partners.clients.index'));

    withTenant(function () {
        $partner = Partner::query()->where('email', 'cliente-fornecedor@test.com')->first();
        expect($partner)->not->toBeNull()
            ->and($partner->is_client)->toBeTrue()
            ->and($partner->is_supplier)->toBeTrue();
    });
});

test('lead rejeita documento fiscal no cadastro', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.leads.store'), [
        'type' => 'pj',
        'name' => 'Lead Com CNPJ',
        'document' => '12345678000199',
    ]);

    $response->assertSessionHasErrors('document');
});

test('lead aceita allow_credit_exceed serializado como 0', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.leads.store'), [
        'type' => 'pj',
        'legal_name' => 'Lead Credit Exceed Zero',
        'allow_credit_exceed' => 0,
        'credit_limit' => 0,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('partners.leads.index'));

    withTenant(function () {
        expect(Partner::query()->where('legal_name', 'Lead Credit Exceed Zero')->exists())->toBeTrue();
    });
});

test('fornecedor em json não rejeita allow_credit_exceed falso e volta para a tela de origem', function () {
    actingAsTenantUser();

    $response = $this->from(route('products.index'))->postJson(route('partners.suppliers.store'), [
        'type' => 'pj',
        'legal_name' => 'Fornecedor Relacao Modal',
        'document' => '27.941.003/0001-86',
        'allow_credit_exceed' => false,
        'credit_limit' => null,
        '_relation_entity' => 'supplierPartner',
        '_relation_modal' => true,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('products.index'));
    $response->assertSessionHas('relation_saved.entity', 'supplierPartner');

    withTenant(function () {
        expect(Partner::query()->where('legal_name', 'Fornecedor Relacao Modal')->exists())->toBeTrue();
    });
});

test('fornecedor aceita allow_credit_exceed serializado como string 0', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.suppliers.store'), [
        'type' => 'pj',
        'legal_name' => 'Fornecedor Credit Exceed Zero',
        'document' => '27.941.003/0001-86',
        'allow_credit_exceed' => '0',
        'credit_limit' => '0',
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('partners.suppliers.index'));

    withTenant(function () {
        expect(Partner::query()->where('legal_name', 'Fornecedor Credit Exceed Zero')->exists())->toBeTrue();
    });
});

test('cliente rejeita cnpj com digito verificador invalido', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'legal_name' => 'Cliente CNPJ Invalido',
        'document' => '11.111.111/1111-11',
    ]);

    $response->assertSessionHasErrors('document');
});

test('cliente aceita cnpj com digito verificador valido', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'legal_name' => 'Cliente CNPJ Valido',
        'document' => '04.256.253/0001-81',
        'email' => 'cliente-cnpj-valido@test.com',
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('partners.clients.index'));
});

test('lead aceita payload do formulário com campos ocultos vazios', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.leads.store'), [
        'type' => 'pf',
        'legal_name' => 'QA Lead Browser',
        'document' => '',
        'phone_2' => '',
        'credit_limit' => '',
        'commercial_responsible_id' => null,
        'bank_accounts' => [],
    ]);

    $response->assertRedirect(route('partners.leads.index'));

    withTenant(function () {
        expect(Partner::query()->where('legal_name', 'QA Lead Browser')->exists())->toBeTrue();
    });
});

test('atualizar cliente permite marcar papel adicional de fornecedor', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Cliente Multi Papel QA',
            'legal_name' => 'Cliente Multi Papel QA LTDA',
            'document' => '19131243000197',
            'email' => 'multi-papel-qa@test.com',
            'is_client' => true,
            'is_supplier' => false,
        ]);
    });

    $this->put(route('partners.clients.update', $partner), [
        'name' => $partner->name,
        'legal_name' => $partner->legal_name,
        'type' => 'pj',
        'document' => '19131243000197',
        'is_client' => false,
        'is_supplier' => true,
    ])->assertRedirect();

    withTenant(function () use ($partner) {
        $fresh = $partner->fresh();

        expect($fresh->is_client)->toBeTrue()
            ->and($fresh->is_supplier)->toBeTrue();
    });
});

test('atualizar cliente preserva o termo de busca no redirect e na listagem', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Ana Souza',
            'legal_name' => 'Ana Souza',
            'document' => '39053344705',
            'email' => 'ana-souza-qa@test.com',
            'is_client' => true,
        ]);
    });

    $response = $this->put(route('partners.clients.update', $partner), [
        'name' => $partner->name,
        'legal_name' => $partner->legal_name,
        'type' => 'pf',
        'document' => '39053344705',
    ]);

    $response->assertRedirect(route('partners.clients.index'));

    $this->get(route('partners.clients.index', ['search' => 'Ana Souza']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Partners/RoleIndex')
            ->where('filters.search', 'Ana Souza'));
});

test('listagem de leads serializa flags e contato para a ficha', function () {
    actingAsTenantUser();

    $lead = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Lead Ficha QA',
            'legal_name' => 'Lead Ficha QA LTDA',
            'phone' => '11988887777',
            'whatsapp' => '11988887777',
            'status' => 'active',
            'is_lead' => true,
            'is_client' => false,
        ]);
    });

    $this->get(route('partners.leads.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Partners/RoleIndex')
            ->where('partnerRole.kind', 'leads')
            ->where('partnerRole.convertToClientRoute', 'partners.leads.convert-to-client')
            ->has('partners.data')
            ->where('partners.data', fn ($rows) => collect($rows)->contains(
                fn ($row) => ($row['id'] ?? null) === $lead->id
                    && ($row['name'] ?? null) === 'Lead Ficha QA'
                    && ($row['is_lead'] ?? false) === true
                    && ($row['is_client'] ?? true) === false
                    && filled($row['phone'] ?? null),
            )));
});

test('overlay show de lead e cliente devolve o payload da ficha', function () {
    actingAsTenantUser();

    [$lead, $client] = withTenant(function () {
        $lead = Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Lead Show Overlay QA',
            'legal_name' => 'Lead Show Overlay QA LTDA',
            'email' => 'lead-show-overlay@test.com',
            'phone' => '11977776666',
            'status' => 'active',
            'is_lead' => true,
            'is_client' => false,
        ]);

        $client = Partner::query()->where('is_client', true)->first()
            ?? Partner::query()->create([
                'type' => PartnerType::Pj,
                'name' => 'Cliente Show Overlay QA',
                'legal_name' => 'Cliente Show Overlay QA LTDA',
                'status' => 'active',
                'is_client' => true,
            ]);

        return [$lead, $client];
    });

    $this->get(route('partners.leads.index', [
        '_modal' => 'show',
        '_record' => $lead->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Partners/RoleIndex')
        ->where('modalProps.partner.id', $lead->id)
        ->where('modalProps.partner.name', 'Lead Show Overlay QA')
        ->where('modalProps.partner.is_lead', true)
        ->where('modalProps.partner.is_client', false)
        ->has('modalProps.partner.contacts')
        ->has('modalProps.partner.addresses')
        ->has('modalProps.partner.bank_accounts')
        ->has('modalProps.partner.roles')
        ->has('modalProps.duplicates')
        ->has('modalProps.activities')
        ->has('modalProps.requiredFieldMeta')
    );

    $this->get(route('partners.clients.index', [
        '_modal' => 'show',
        '_record' => $client->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Partners/RoleIndex')
        ->where('modalProps.partner.id', $client->id)
        ->where('modalProps.partner.is_client', true)
        ->has('modalProps.partner.contacts')
        ->has('modalProps.partner.addresses')
        ->has('modalProps.partner.bank_accounts')
        ->has('modalProps.duplicates')
        ->has('modalProps.activities')
    );
});

test('tornar lead cliente seta is_client no mesmo cadastro', function () {
    actingAsTenantUser();

    $lead = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Lead Tornar Cliente QA',
            'legal_name' => 'Lead Tornar Cliente QA LTDA',
            'email' => 'lead-tornar-cliente@test.com',
            'status' => 'active',
            'is_lead' => true,
            'is_client' => false,
        ]);
    });

    $this->from(route('partners.leads.index'))
        ->post(route('partners.leads.convert-to-client', $lead))
        ->assertRedirect(route('partners.leads.index'))
        ->assertSessionHas('success');

    withTenant(function () use ($lead) {
        $fresh = $lead->fresh();
        $sameDocumentCount = Partner::query()
            ->where('email', 'lead-tornar-cliente@test.com')
            ->count();

        expect($fresh->id)->toBe($lead->id)
            ->and($fresh->is_lead)->toBeTrue()
            ->and($fresh->is_client)->toBeTrue()
            ->and($fresh->roles()->where('role_key', 'client')->exists())->toBeTrue()
            ->and($sameDocumentCount)->toBe(1);
    });
});

test('tornar cliente recusa parceiro que não é lead', function () {
    actingAsTenantUser();

    $client = withTenant(function () {
        return Partner::query()->where('is_client', true)->where('is_lead', false)->first()
            ?? Partner::query()->create([
                'type' => PartnerType::Pj,
                'name' => 'Somente Cliente QA',
                'legal_name' => 'Somente Cliente QA LTDA',
                'status' => 'active',
                'is_client' => true,
                'is_lead' => false,
            ]);
    });

    $this->post(route('partners.leads.convert-to-client', $client))
        ->assertNotFound();
});

test('funcionário força pessoa física e exige cpf', function () {
    actingAsTenantUser();

    $this->post(route('partners.employees.store'), [
        'type' => 'pj',
        'name' => 'Funcionário PJ',
    ])->assertSessionHasErrors('document');

    $response = $this->post(route('partners.employees.store'), [
        'type' => 'pf',
        'name' => 'Maria Funcionária',
        'document' => '52998224725',
    ]);

    $response->assertRedirect(route('partners.employees.index'));

    withTenant(function () {
        $partner = Partner::query()->where('name', 'Maria Funcionária')->first();
        expect($partner)->not->toBeNull()
            ->and($partner->is_employee)->toBeTrue()
            ->and($partner->type->value)->toBe('pf');
    });
});

test('modal de relação de cliente abre o cadastro com papel de cliente', function () {
    actingAsTenantUser();

    $response = $this->getJson(route('relation-modal.show', [
        'entity' => 'client',
        '_modal' => 'create',
    ]));

    $response->assertOk()
        ->assertJsonPath('kind', 'client')
        ->assertJsonPath('props.fixedRoleFlag', 'is_client');
});
