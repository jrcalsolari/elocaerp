<?php

use App\Models\Branch;
use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('listagem de depósitos carrega overlay e filtros', function () {
    $this->get(route('settings.warehouses.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Warehouses/Index')
            ->has('warehouses.data')
            ->has('branches')
            ->has('tqlSchema')
            ->has('fieldLabels')
        );
});

test('busca de depósitos filtra por código ou nome', function () {
    $branch = withTenant(fn () => Branch::query()->first());

    $match = withTenant(fn () => Warehouse::query()->create([
        'branch_id' => $branch->id,
        'code' => 'WH-QA-SRC',
        'name' => 'Depósito Busca Único',
        'active' => true,
    ]));

    $this->get(route('settings.warehouses.index', ['search' => 'WH-QA-SRC']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Warehouses/Index')
            ->where('filters.search', 'WH-QA-SRC')
            ->has('warehouses.data', 1)
            ->where('warehouses.data.0.id', $match->id)
        );

    $this->get(route('settings.warehouses.index', ['search' => 'zzzz-inexistente']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.search', 'zzzz-inexistente')
            ->has('warehouses.data', 0)
        );
});

test('create de depósito exige filial código e nome', function () {
    $this->from(route('settings.warehouses.index'))
        ->post(route('settings.warehouses.store'), [])
        ->assertRedirect(route('settings.warehouses.index'))
        ->assertSessionHasErrors(['branch_id', 'code', 'name']);
});

test('usuário autenticado pode criar depósito', function () {
    $branch = withTenant(fn () => Branch::query()->first());

    $this->post(route('settings.warehouses.store'), [
        'branch_id' => $branch->id,
        'code' => 'WH-QA-NEW',
        'name' => 'Depósito QA Novo',
        'active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(fn () => expect(
        Warehouse::query()->where('code', 'WH-QA-NEW')->where('name', 'Depósito QA Novo')->exists()
    )->toBeTrue());
});

test('usuário autenticado pode atualizar depósito', function () {
    $warehouse = withTenant(fn () => Warehouse::query()->first());

    $this->put(route('settings.warehouses.update', $warehouse), [
        'branch_id' => $warehouse->branch_id,
        'code' => $warehouse->code,
        'name' => 'Depósito QA Editado',
        'active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(fn () => expect($warehouse->fresh()->name)->toBe('Depósito QA Editado'));
});

test('modal edit de depósito devolve o registro correto', function () {
    $warehouse = withTenant(fn () => Warehouse::query()->first());

    $this->get(route('settings.warehouses.index', [
        '_modal' => 'edit',
        '_record' => $warehouse->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Warehouses/Index')
            ->where('modalProps.record.id', $warehouse->id)
            ->where('modalProps.record.code', $warehouse->code)
            ->has('modalProps.branches')
            ->has('modalProps.fieldTechnicians')
        );
});

test('pode criar depósito mochila vinculado a colaborador', function () {
    $branch = withTenant(fn () => Branch::query()->first());
    $technicianId = withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Técnico Mochila',
            'name' => 'Técnico Mochila',
            'type' => 'pf',
            'document' => '12345678909',
            'is_employee' => true,
            'status' => 'active',
        ]);

        return FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
        ])->id;
    });

    $this->post(route('settings.warehouses.store'), [
        'branch_id' => $branch->id,
        'code' => 'MOCHILA-QA-1',
        'name' => 'Mochila QA',
        'active' => true,
        'is_field_backpack' => true,
        'field_technician_id' => $technicianId,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () use ($technicianId) {
        $warehouse = Warehouse::query()->where('code', 'MOCHILA-QA-1')->first();
        expect($warehouse)->not->toBeNull()
            ->and($warehouse->is_field_backpack)->toBeTrue()
            ->and($warehouse->field_technician_id)->toBe($technicianId);
    });
});

test('não permite segunda mochila para o mesmo colaborador', function () {
    $branch = withTenant(fn () => Branch::query()->first());
    $technicianId = withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Técnico Duplicado',
            'name' => 'Técnico Duplicado',
            'type' => 'pf',
            'document' => '98765432100',
            'is_employee' => true,
            'status' => 'active',
        ]);

        return FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
        ])->id;
    });

    withTenant(function () use ($branch, $technicianId) {
        Warehouse::query()->create([
            'branch_id' => $branch->id,
            'code' => 'MOCHILA-EXIST',
            'name' => 'Mochila existente',
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technicianId,
        ]);
    });

    $this->from(route('settings.warehouses.index'))
        ->post(route('settings.warehouses.store'), [
            'branch_id' => $branch->id,
            'code' => 'MOCHILA-DUP',
            'name' => 'Mochila duplicada',
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technicianId,
        ])
        ->assertRedirect(route('settings.warehouses.index'))
        ->assertSessionHasErrors('field_technician_id');
});

test('desligar mochila remove vínculo com colaborador', function () {
    $branch = withTenant(fn () => Branch::query()->first());
    $warehouseId = withTenant(function () use ($branch) {
        $partner = Partner::query()->create([
            'legal_name' => 'Técnico Toggle',
            'name' => 'Técnico Toggle',
            'type' => 'pf',
            'document' => '71348526017',
            'is_employee' => true,
            'status' => 'active',
        ]);
        $technicianId = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
        ])->id;

        return Warehouse::query()->create([
            'branch_id' => $branch->id,
            'code' => 'MOCHILA-OFF',
            'name' => 'Mochila off',
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technicianId,
        ])->id;
    });

    $warehouse = withTenant(fn () => Warehouse::query()->findOrFail($warehouseId));

    $this->put(route('settings.warehouses.update', $warehouse), [
        'branch_id' => $warehouse->branch_id,
        'code' => $warehouse->code,
        'name' => $warehouse->name,
        'active' => true,
        'is_field_backpack' => false,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () use ($warehouseId) {
        $fresh = Warehouse::query()->findOrFail($warehouseId);
        expect($fresh->is_field_backpack)->toBeFalse()
            ->and($fresh->field_technician_id)->toBeNull();
    });
});
