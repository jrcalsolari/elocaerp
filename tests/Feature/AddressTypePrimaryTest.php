<?php

use App\Models\AddressType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    withTenant(function () {
        if (! Schema::hasColumn('address_types', 'is_primary')) {
            Schema::table('address_types', function ($table) {
                $table->boolean('is_primary')->default(false);
            });
        }
    });
});

test('usuário autenticado pode listar tipos de endereço', function () {
    actingAsTenantUser();

    $this->get(route('settings.address-types.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Lookup/Index')
            ->where('title', 'Tipos de endereço')
        );
});

test('apenas um tipo de endereço pode ser principal', function () {
    actingAsTenantUser();

    withTenant(function () {
        AddressType::query()->update(['is_primary' => false]);
        $first = AddressType::query()->first();
        $second = AddressType::query()->where('id', '!=', $first->id)->first();

        $this->put(route('settings.address-types.update', $first), [
            'is_primary' => true,
        ])->assertRedirect();

        expect($first->fresh()->is_primary)->toBeTrue()
            ->and($second->fresh()->is_primary)->toBeFalse();

        $this->put(route('settings.address-types.update', $second), [
            'is_primary' => true,
        ])->assertRedirect();

        expect($second->fresh()->is_primary)->toBeTrue()
            ->and($first->fresh()->is_primary)->toBeFalse();
    });
});

test('não permite excluir tipo de endereço principal', function () {
    actingAsTenantUser();

    withTenant(function () {
        $primary = AddressType::query()->where('is_primary', true)->first()
            ?? AddressType::query()->first();

        $primary->update(['is_primary' => true]);
        AddressType::clearOtherPrimaries($primary->id);

        $this->delete(route('settings.address-types.destroy', $primary))
            ->assertRedirect()
            ->assertSessionHasErrors('name');
    });
});

test('não permite desmarcar o único tipo de endereço principal', function () {
    actingAsTenantUser();

    withTenant(function () {
        $primary = AddressType::query()->where('is_primary', true)->first()
            ?? AddressType::query()->first();

        $primary->update(['is_primary' => true]);
        AddressType::clearOtherPrimaries($primary->id);

        $this->put(route('settings.address-types.update', $primary), [
            'is_primary' => false,
        ])->assertRedirect()->assertSessionHasErrors('is_primary');

        expect($primary->fresh()->is_primary)->toBeTrue();
    });
});
