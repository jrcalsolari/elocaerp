<?php

use App\Models\ProductUnit;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('listagem de unidades usa título da aba e overlay', function () {
    $this->get(route('settings.product-units.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Lookup/Index')
            ->where('title', 'Unidades')
            ->where('entityLabel', 'unidade')
            ->has('items.data')
            ->has('tqlSchema')
        );
});

test('busca de unidades filtra por código ou nome', function () {
    $match = withTenant(fn () => ProductUnit::query()->create([
        'code' => 'QA-UN',
        'name' => 'Unidade QA Busca',
        'active' => true,
    ]));

    $this->get(route('settings.product-units.index', ['search' => 'QA-UN']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.search', 'QA-UN')
            ->has('items.data', 1)
            ->where('items.data.0.id', $match->id)
        );

    $this->get(route('settings.product-units.index', ['search' => 'zzzz-inexistente']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.search', 'zzzz-inexistente')
            ->has('items.data', 0)
        );
});

test('create de unidade exige código e nome', function () {
    $this->from(route('settings.product-units.index'))
        ->post(route('settings.product-units.store'), [])
        ->assertRedirect(route('settings.product-units.index'))
        ->assertSessionHasErrors(['code', 'name']);
});

test('usuário autenticado pode criar unidade', function () {
    $this->post(route('settings.product-units.store'), [
        'code' => 'QA1',
        'name' => 'Unidade QA Nova',
        'active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(fn () => expect(
        ProductUnit::query()->where('code', 'QA1')->where('name', 'Unidade QA Nova')->exists()
    )->toBeTrue());
});

test('unidade rejeita código duplicado', function () {
    $this->post(route('settings.product-units.store'), [
        'code' => 'UN',
        'name' => 'Unidade Duplicada',
        'active' => true,
    ])->assertSessionHasErrors('code');
});

test('usuário autenticado pode atualizar unidade', function () {
    $unit = withTenant(fn () => ProductUnit::query()->create([
        'code' => 'QA2',
        'name' => 'Unidade QA Original',
        'active' => true,
    ]));

    $this->put(route('settings.product-units.update', $unit), [
        'code' => 'QA2',
        'name' => 'Unidade QA Editada',
        'active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(fn () => expect($unit->fresh()->name)->toBe('Unidade QA Editada'));
});

test('modal edit de unidade devolve o registro correto', function () {
    $unit = withTenant(fn () => ProductUnit::query()->where('code', 'UN')->first()
        ?? ProductUnit::query()->first());

    $this->get(route('settings.product-units.index', [
        '_modal' => 'edit',
        '_record' => $unit->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Lookup/Index')
            ->where('modalProps.record.id', $unit->id)
            ->where('modalProps.record.code', $unit->code)
        );
});

test('usuário autenticado pode excluir unidade sem vínculos', function () {
    $unit = withTenant(fn () => ProductUnit::query()->create([
        'code' => 'DEL',
        'name' => 'Unidade QA Excluir',
        'active' => true,
    ]));

    $this->delete(route('settings.product-units.destroy', $unit))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    withTenant(fn () => expect(ProductUnit::query()->find($unit->id))->toBeNull());
});
