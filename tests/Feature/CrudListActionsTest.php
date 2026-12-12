<?php

use App\Enums\EntityType;
use App\Models\Branch;
use App\Models\ContactType;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode excluir filial', function () {
    actingAsTenantUser();

    $branch = withTenant(fn () => Branch::query()->create([
        'name' => 'Filial Excluir',
        'active' => true,
        'is_main' => false,
    ]));

    $this->delete(route('branches.destroy', $branch))
        ->assertRedirect();

    withTenant(fn () => expect(Branch::query()->find($branch->id))->toBeNull());
});

test('usuário autenticado não pode excluir filial matriz', function () {
    actingAsTenantUser();

    $branch = withTenant(fn () => Branch::query()->where('is_main', true)->first());

    $this->delete(route('branches.destroy', $branch))
        ->assertRedirect()
        ->assertSessionHasErrors('branch');

    withTenant(fn () => expect(Branch::query()->find($branch->id))->not->toBeNull());
});

test('usuário autenticado pode excluir filiais em massa', function () {
    actingAsTenantUser();

    $ids = withTenant(function () {
        $a = Branch::query()->create(['name' => 'Bulk A', 'active' => true, 'is_main' => false]);
        $b = Branch::query()->create(['name' => 'Bulk B', 'active' => true, 'is_main' => false]);

        return [$a->id, $b->id];
    });

    $this->post(route('branches.bulk-destroy'), ['ids' => $ids])
        ->assertRedirect();

    withTenant(function () use ($ids) {
        expect(Branch::query()->whereIn('id', $ids)->count())->toBe(0);
    });
});

test('usuário autenticado pode excluir lookup em massa', function () {
    actingAsTenantUser();

    $ids = withTenant(function () {
        $a = ContactType::query()->create(['name' => 'Tipo A', 'active' => true]);
        $b = ContactType::query()->create(['name' => 'Tipo B', 'active' => true]);

        return [$a->id, $b->id];
    });

    $this->post(route('settings.contact-types.bulk-destroy'), ['ids' => $ids])
        ->assertRedirect();

    withTenant(function () use ($ids) {
        expect(ContactType::query()->whereIn('id', $ids)->count())->toBe(0);
    });
});

test('usuário autenticado pode excluir parceiro sem vínculos', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->create([
        'type' => 'pj',
        'name' => 'Parceiro Isolado',
        'is_client' => true,
    ]));

    $this->delete(route('partners.destroy', $partner))
        ->assertRedirect(route('partners.index'));

    withTenant(fn () => expect(Partner::query()->find($partner->id))->toBeNull());
});

test('usuário autenticado não pode excluir parceiro com título financeiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->create([
        'type' => 'pj',
        'name' => 'Parceiro Com Título',
        'is_client' => true,
    ]));

    withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'partner_id' => $partner->id,
        'amount' => 100,
        'due_date' => now()->addDays(10),
    ]));

    $this->delete(route('partners.destroy', $partner))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(Partner::query()->find($partner->id))->not->toBeNull());
});

test('usuário autenticado pode excluir produto sem vínculos', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->create([
        'name' => 'Produto Isolado',
        'control_mode' => 'quantity_tracked',
    ]));

    $this->delete(route('products.destroy', $product))
        ->assertRedirect();

    withTenant(fn () => expect(Product::query()->find($product->id))->toBeNull());
});

test('usuário autenticado não pode excluir depósito com saldo', function () {
    actingAsTenantUser();

    $warehouse = withTenant(fn () => Warehouse::query()->first());

    withTenant(function () use ($warehouse) {
        StockBalance::query()->firstOrCreate(
            ['product_id' => Product::query()->first()->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 5, 'reserved_quantity' => 0],
        );
    });

    $this->delete(route('settings.warehouses.destroy', $warehouse))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(Warehouse::query()->find($warehouse->id))->not->toBeNull());
});

test('usuário autenticado não pode excluir situação em uso', function () {
    actingAsTenantUser();

    $status = withTenant(fn () => StatusDefinition::query()->where('entity_type', EntityType::Partner->value)->first());
    $partner = withTenant(fn () => Partner::query()->create([
        'type' => 'pj',
        'name' => 'Parceiro Status',
        'status' => $status->key,
        'is_client' => true,
    ]));

    $this->delete(route('settings.statuses.destroy', $status))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(StatusDefinition::query()->find($status->id))->not->toBeNull());
    withTenant(fn () => expect(Partner::query()->find($partner->id))->not->toBeNull());
});

test('exclusão em massa falha inteira quando um registro tem vínculo', function () {
    actingAsTenantUser();

    [$blockedId, $freeId] = withTenant(function () {
        $blocked = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Parceiro Bloqueado',
            'is_client' => true,
        ]);

        FinancialTitle::query()->create([
            'type' => 'receivable',
            'partner_id' => $blocked->id,
            'amount' => 50,
            'due_date' => now()->addDays(5),
        ]);

        $free = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Parceiro Livre Bulk',
            'is_client' => true,
        ]);

        return [$blocked->id, $free->id];
    });

    $this->post(route('partners.bulk-destroy'), ['ids' => [$blockedId, $freeId]])
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(function () use ($blockedId, $freeId) {
        expect(Partner::query()->whereIn('id', [$blockedId, $freeId])->count())->toBe(2);
    });
});
