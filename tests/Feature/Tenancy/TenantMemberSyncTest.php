<?php

use App\Models\TenantMember;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('sincroniza membro ao vincular usuário', function () {
    actingAsTenantUser();

    $user = User::factory()->create();
    tenant()->users()->attach($user->id);

    app(TenantMemberSyncService::class)->upsertForTenant(tenant('id'), $user);

    expect(TenantMember::query()->find($user->id))
        ->not->toBeNull()
        ->and(TenantMember::query()->find($user->id)->is_active)->toBeTrue();
});
