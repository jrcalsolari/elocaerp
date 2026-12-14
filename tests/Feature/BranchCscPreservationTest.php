<?php

use App\Models\Branch;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function branchWithCsc(): Branch
{
    return withTenant(fn () => Branch::query()->create([
        'name' => 'Filial CSC '.uniqid(),
        'active' => true,
        'is_main' => false,
        'csc' => 'CSC-SEGREDO-123',
        'csc_id' => '000001',
    ]));
}

test('QA2-X-015: salvar a filial com o CSC vazio (campo oculto no form) não apaga o CSC gravado', function () {
    $branch = branchWithCsc();

    $this->put(route('branches.update', $branch), ['name' => 'Filial CSC renomeada', 'csc' => null, 'csc_id' => null])
        ->assertSessionHasNoErrors();

    $fresh = withTenant(fn () => $branch->fresh());

    expect($fresh->name)->toBe('Filial CSC renomeada')
        ->and($fresh->csc)->toBe('CSC-SEGREDO-123')
        ->and($fresh->csc_id)->toBe('000001');
});

test('QA2-X-015: informar um CSC novo substitui o anterior', function () {
    $branch = branchWithCsc();

    $this->put(route('branches.update', $branch), ['csc' => 'CSC-NOVO-456', 'csc_id' => '000002'])
        ->assertSessionHasNoErrors();

    $fresh = withTenant(fn () => $branch->fresh());

    expect($fresh->csc)->toBe('CSC-NOVO-456')
        ->and($fresh->csc_id)->toBe('000002');
});

test('QA2-X-015: o modal de edição informa que o CSC está configurado e mostra o ID, sem expor o CSC', function () {
    $branch = branchWithCsc();

    $this->get(route('branches.index', ['_modal' => 'edit', '_record' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branches/Index')
            ->where('modalProps.cscInfo.configured', true)
            ->where('modalProps.cscInfo.csc_id', '000001')
            ->missing('modalProps.record.csc')
            ->missing('modalProps.cscInfo.csc'));
});
