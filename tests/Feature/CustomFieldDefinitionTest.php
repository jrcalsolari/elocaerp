<?php

use App\Enums\EntityType;
use App\Models\CustomFieldDefinition;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar campos extras no padrão de listagem', function () {
    actingAsTenantUser();

    $this->get(route('settings.custom-fields.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/CustomFields/Index')
            ->has('fields.data')
            ->has('tqlSchema')
            ->has('fieldLabels')
            ->has('entityTypes')
            ->has('fieldTypes')
            ->missing('entityType')
        );
});

test('modal de criação de campo extra devolve props do formulário', function () {
    actingAsTenantUser();

    $this->get(route('settings.custom-fields.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/CustomFields/Index')
            ->has('modalProps.entityTypes')
            ->has('modalProps.fieldTypes')
            ->where('modalProps.record', null)
        );
});

test('usuário autenticado pode cadastrar campo extra', function () {
    actingAsTenantUser();

    $this->post(route('settings.custom-fields.store'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'key' => 'numero_frota',
        'label' => 'Número da frota',
        'type' => 'text',
        'group' => 'Operação',
        'sort_order' => 1,
        'active' => true,
    ])->assertRedirect();

    withTenant(function () {
        $field = CustomFieldDefinition::query()->where('key', 'numero_frota')->first();
        expect($field)->not->toBeNull();
        expect($field->label)->toBe('Número da frota');
        expect($field->entity_type)->toBe(EntityType::Partner);
        expect($field->scope?->value)->toBe('clients');
    });
});

test('permite mesma chave em escopos diferentes de parceiro', function () {
    actingAsTenantUser();

    $this->post(route('settings.custom-fields.store'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'key' => 'ie',
        'label' => 'IE Cliente',
        'type' => 'text',
        'active' => true,
    ])->assertRedirect();

    $this->post(route('settings.custom-fields.store'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'suppliers',
        'key' => 'ie',
        'label' => 'IE Fornecedor',
        'type' => 'text',
        'active' => true,
    ])->assertRedirect();

    withTenant(function () {
        expect(CustomFieldDefinition::query()->where('key', 'ie')->count())->toBe(2);
    });
});

test('recusa chave duplicada no mesmo escopo', function () {
    actingAsTenantUser();

    withTenant(fn () => CustomFieldDefinition::query()->create([
        'entity_type' => EntityType::Partner,
        'scope' => 'clients',
        'key' => 'regiao',
        'label' => 'Região',
        'type' => 'text',
        'active' => true,
    ]));

    $this->post(route('settings.custom-fields.store'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'key' => 'regiao',
        'label' => 'Região duplicada',
        'type' => 'text',
        'active' => true,
    ])->assertSessionHasErrors('key');
});

test('usuário autenticado pode atualizar campo extra', function () {
    actingAsTenantUser();

    $field = withTenant(fn () => CustomFieldDefinition::query()->create([
        'entity_type' => EntityType::Product,
        'key' => 'largura_util',
        'label' => 'Largura',
        'type' => 'number',
        'active' => true,
        'sort_order' => 1,
    ]));

    $this->put(route('settings.custom-fields.update', $field), [
        'label' => 'Largura útil',
        'type' => 'number',
        'group' => 'Dimensões',
        'sort_order' => 2,
        'active' => true,
    ])->assertRedirect();

    withTenant(function () use ($field) {
        expect($field->fresh()->label)->toBe('Largura útil');
        expect($field->fresh()->group)->toBe('Dimensões');
    });
});
