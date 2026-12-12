<?php

/**
 * Âncoras I (T83–T87): publicar, menu Inertia, permissão, paginação e template publicado.
 */

use App\Models\ConstrutorPage;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['construtor.default_render_mode' => 'codegen', 'ai.providers.openai.key' => null]);
    $this->admin = User::query()->where('email', 'admin@gestaohub.test')->first();
    actingAsTenantUser($this->admin);
});

it('T85 blocks construtor index for users without construtor.use', function () {
    $restricted = User::factory()->create();
    $tenant = Tenant::query()->find('demo');

    tenancy()->initialize($tenant);
    $tenant->users()->syncWithoutDetaching([$restricted->id]);
    app(TenantMemberSyncService::class)->upsertForTenant($tenant->getKey(), $restricted);

    $role = Role::query()->firstOrCreate(
        ['name' => 'read-only-no-construtor', 'guard_name' => 'web'],
        ['id' => (string) Str::uuid()],
    );
    $role->syncPermissions([]);
    $restricted->syncRoles([$role->name]);

    $this->actingAs($restricted);

    $this->get(route('construtor.index'))->assertForbidden();
});

afterEach(function () {
    withTenant(function () {
        ConstrutorPage::query()
            ->where(function ($query) {
                $query->where('slug', 'like', 'publicada-menu-%')
                    ->orWhere('slug', 'like', 'cash-flow-pub-%')
                    ->orWhere('slug', 'like', 'paginated-pub-%');
            })
            ->each(fn (ConstrutorPage $page) => $page->forceDelete());
    });
});
