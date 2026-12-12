<?php

use App\Models\Branch;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('keeps a single main branch when another is marked as main', function () {
    actingAsTenantUser();

    [$firstIsMain, $secondIsMain, $mainCount] = withTenant(function () {
        $first = Branch::query()->create([
            'name' => 'Matriz QA A',
            'active' => true,
            'is_main' => true,
        ]);

        $second = Branch::query()->create([
            'name' => 'Matriz QA B',
            'active' => true,
            'is_main' => true,
        ]);

        return [
            $first->fresh()->is_main,
            $second->fresh()->is_main,
            Branch::query()->where('is_main', true)->count(),
        ];
    });

    expect($firstIsMain)->toBeFalse()
        ->and($secondIsMain)->toBeTrue()
        ->and($mainCount)->toBe(1);
});

it('returns branch modal props for edit partial reload', function () {
    actingAsTenantUser();

    $branch = withTenant(fn () => Branch::query()->create([
        'name' => 'Filial Teste',
        'active' => true,
    ]));

    $response = $this->get(route('branches.index', [
        '_modal' => 'edit',
        '_record' => $branch->id,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Branches/Index')
        ->has('modalProps.record')
        ->where('modalProps.record.id', $branch->id)
        ->where('modalProps.record.name', 'Filial Teste'));
});

it('persists a branch and returns it on edit modal', function () {
    actingAsTenantUser();

    $this->post(route('branches.store'), [
        'name' => 'QA Filial Persist',
        'active' => true,
        'is_main' => false,
    ])->assertRedirect(route('branches.index'));

    $branch = withTenant(fn () => Branch::query()->where('name', 'QA Filial Persist')->first());

    expect($branch)->not->toBeNull();

    $this->get(route('branches.index', [
        '_modal' => 'edit',
        '_record' => $branch->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Branches/Index')
        ->where('modalProps.record.id', $branch->id)
        ->where('modalProps.record.name', 'QA Filial Persist'));
});

it('returns empty branch list for unknown search', function () {
    actingAsTenantUser();

    $this->get(route('branches.index', ['search' => 'ZZZ-QA-EMPTY']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branches/Index')
            ->where('branches.total', 0)
            ->where('filters.search', 'ZZZ-QA-EMPTY'));
});

it('returns branch modal props for create partial reload', function () {
    actingAsTenantUser();

    $response = $this->get(route('branches.index', [
        '_modal' => 'create',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Branches/Index')
        ->has('modalProps')
        ->where('modalProps.record', null));
});
