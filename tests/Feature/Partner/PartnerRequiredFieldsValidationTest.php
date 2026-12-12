<?php

use App\Enums\EntityType;
use App\Models\FormRequiredField;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('cliente exige campo extra configurado pelo tenant', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => 'clients',
            'field_key' => 'email',
        ]);
    });

    $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'legal_name' => 'Cliente Sem Email Ltda',
        'document' => '11222333000181',
    ])->assertSessionHasErrors('email');

    $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'legal_name' => 'Cliente Com Email Ltda',
        'document' => '22333444000181',
        'email' => 'cliente-com-email@test.com',
    ])->assertRedirect(route('partners.clients.index'));
});

test('lead não herda obrigatoriedade configurada para clientes', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => 'clients',
            'field_key' => 'email',
        ]);
    });

    $this->post(route('partners.leads.store'), [
        'type' => 'pj',
        'legal_name' => 'Lead Sem Email',
    ])->assertRedirect(route('partners.leads.index'));
});

test('listagem de clientes expõe requiredFields resolvidos no formulário', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => 'clients',
            'field_key' => 'email',
        ]);
    });

    $response = $this->get(route('partners.clients.index'));

    $response->assertOk();

    $requiredFields = $response->original->getData()['page']['props']['partnerFormProps']['requiredFields'];

    expect($requiredFields)->toContain('legal_name')
        ->and($requiredFields)->toContain('email');
});

test('legal_name continua obrigatório mesmo sem configuração extra', function () {
    actingAsTenantUser();

    $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'document' => '11222333000181',
    ])->assertSessionHasErrors('name');
});

test('lead mínimo só com nome é persistido sem documento', function () {
    actingAsTenantUser();

    $this->post(route('partners.leads.store'), [
        'type' => 'pf',
        'legal_name' => 'Lead Minimo QA',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('partners.leads.index'));

    withTenant(function () {
        $lead = Partner::query()->where('legal_name', 'Lead Minimo QA')->first();

        expect($lead)->not->toBeNull()
            ->and($lead->is_lead)->toBeTrue()
            ->and($lead->document)->toBeNull();
    });
});

test('lead sem nome falha com erro no campo legal_name', function () {
    actingAsTenantUser();

    $this->post(route('partners.leads.store'), [
        'type' => 'pf',
    ])->assertSessionHasErrors('legal_name')
        ->assertSessionDoesntHaveErrors('document');
});

test('lead ignora documento residual na config de campos obrigatórios', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => 'leads',
            'field_key' => 'document',
        ]);
    });

    $this->post(route('partners.leads.store'), [
        'type' => 'pj',
        'legal_name' => 'Lead Sem Documento Residual',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('partners.leads.index'));

    withTenant(function () {
        expect(Partner::query()->where('legal_name', 'Lead Sem Documento Residual')->exists())->toBeTrue();
    });
});

test('listagem de leads não exige documento no formulário', function () {
    actingAsTenantUser();

    $requiredFields = $this->get(route('partners.leads.index'))
        ->assertOk()
        ->original->getData()['page']['props']['partnerFormProps']['requiredFields'];

    expect($requiredFields)->toContain('legal_name')
        ->and($requiredFields)->not->toContain('document');
});
