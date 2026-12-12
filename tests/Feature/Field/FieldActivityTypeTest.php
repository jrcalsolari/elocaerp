<?php

use App\Models\FieldActivityType;
use App\Support\Field\FieldActivityColor;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagem de tipos de atividade está disponível', function () {
    actingAsTenantUser();

    $this->get(route('field.activity-types.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/ActivityTypes/Index')
            ->has('items.data'));
});

test('cria tipo de atividade com cor hexadecimal livre', function () {
    actingAsTenantUser();

    $this->post(route('field.activity-types.store'), [
        'name' => 'QA Cor Livre',
        'color' => '#c2185b',
        'default_duration_minutes' => 45,
    ])->assertRedirect();

    $record = withTenant(fn () => FieldActivityType::query()->where('name', 'QA Cor Livre')->first());

    expect($record)->not->toBeNull()
        ->and($record->color)->toBe('#C2185B');
});

test('aceita token antigo e grava hex', function () {
    actingAsTenantUser();

    $this->post(route('field.activity-types.store'), [
        'name' => 'QA Token Azul',
        'color' => 'blue',
        'default_duration_minutes' => 60,
    ])->assertRedirect();

    $record = withTenant(fn () => FieldActivityType::query()->where('name', 'QA Token Azul')->first());

    expect($record?->color)->toBe('#3B82F6');
});

test('rejeita cor inválida', function () {
    actingAsTenantUser();

    $this->from(route('field.activity-types.index'))
        ->post(route('field.activity-types.store'), [
            'name' => 'QA Cor Inválida',
            'color' => 'not-a-color',
            'default_duration_minutes' => 60,
        ])
        ->assertRedirect(route('field.activity-types.index'))
        ->assertSessionHasErrors('color');
});

test('modal de edição devolve a cor em hex', function () {
    actingAsTenantUser();

    $record = withTenant(fn () => FieldActivityType::query()->create([
        'name' => 'QA Modal Hex',
        'color' => 'emerald',
        'default_duration_minutes' => 30,
    ]));

    $this->get(route('field.activity-types.index', [
        '_modal' => 'edit',
        '_record' => $record->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Field/ActivityTypes/Index')
        ->where('modalProps.record.id', $record->id)
        ->where('modalProps.record.color', '#10B981'));
});

test('lookup mobile devolve hex para os apps', function () {
    actingAsTenantUser();

    $id = withTenant(fn () => FieldActivityType::query()->create([
        'name' => 'QA Lookup Cor',
        'color' => '#8B5CF6',
        'default_duration_minutes' => 60,
    ])->id);

    $this->getJson(route('api.field.mobile.lookups.activity-types'))
        ->assertOk()
        ->assertJsonFragment([
            'id' => $id,
            'name' => 'QA Lookup Cor',
            'color' => '#8B5CF6',
        ]);
});

test('atualiza cor livre e persiste hex', function () {
    actingAsTenantUser();

    $record = withTenant(fn () => FieldActivityType::query()->create([
        'name' => 'QA Update Cor',
        'color' => FieldActivityColor::DEFAULT,
        'default_duration_minutes' => 60,
    ]));

    $this->put(route('field.activity-types.update', $record), [
        'name' => 'QA Update Cor',
        'color' => '#14B8A6',
        'default_duration_minutes' => 90,
    ])->assertRedirect();

    expect(withTenant(fn () => $record->fresh()->color))->toBe('#14B8A6')
        ->and(withTenant(fn () => $record->fresh()->default_duration_minutes))->toBe(90);
});
