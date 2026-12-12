<?php

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerType;
use App\Models\CustomFieldDefinition;
use App\Models\Partner;
use App\Services\CustomField\CustomFieldService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('formulário de cliente expõe apenas campos extras do escopo cliente e genérico', function () {
    actingAsTenantUser();

    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Clients,
            'key' => 'limite_interno',
            'label' => 'Limite interno',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Suppliers,
            'key' => 'prazo_entrega',
            'label' => 'Prazo de entrega',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Generic,
            'key' => 'obs_extra',
            'label' => 'Observação extra',
            'type' => 'text',
            'active' => true,
        ]);
    });

    $response = $this->get(route('partners.clients.index', ['_modal' => 'create']));

    $response->assertOk();

    $definitions = $response->original->getData()['page']['props']['partnerFormProps']['customFieldDefinitions'];
    $keys = collect($definitions)->pluck('key')->all();

    expect($keys)->toContain('limite_interno')
        ->and($keys)->toContain('obs_extra')
        ->and($keys)->not->toContain('prazo_entrega');
});

test('atualizar extras de cliente não apaga extras de fornecedor no mesmo parceiro', function () {
    actingAsTenantUser();

    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Clients,
            'key' => 'limite_interno',
            'label' => 'Limite interno',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Suppliers,
            'key' => 'prazo_entrega',
            'label' => 'Prazo de entrega',
            'type' => 'text',
            'active' => true,
        ]);
    });

    $this->post(route('partners.clients.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Parceiro Dual',
        'legal_name' => 'Parceiro Dual LTDA',
        'document' => '19.131.243/0001-97',
        'custom_fields' => ['limite_interno' => '5000'],
    ])->assertRedirect();

    $partner = withTenant(fn () => Partner::query()->where('document', '19.131.243/0001-97')->first());

    $this->post(route('partners.suppliers.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Parceiro Dual',
        'legal_name' => 'Parceiro Dual LTDA',
        'document' => '19.131.243/0001-97',
        'custom_fields' => ['prazo_entrega' => '15 dias'],
    ])->assertRedirect();

    withTenant(function () use ($partner) {
        expect($partner->fresh()->custom_fields)->toMatchArray([
            'limite_interno' => '5000',
            'prazo_entrega' => '15 dias',
        ]);
    });
});

test('serviço filtra definições por escopo de parceiro', function () {
    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Clients,
            'key' => 'campo_cliente',
            'label' => 'Campo Cliente',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Partner,
            'scope' => FormRequiredScope::Suppliers,
            'key' => 'campo_fornecedor',
            'label' => 'Campo Fornecedor',
            'type' => 'text',
            'active' => true,
        ]);

        $definitions = app(CustomFieldService::class)->getDefinitions(
            EntityType::Partner,
            FormRequiredScope::Clients,
        );

        expect($definitions->pluck('key')->all())->toContain('campo_cliente')
            ->and($definitions->pluck('key')->all())->not->toContain('campo_fornecedor');
    });
});
