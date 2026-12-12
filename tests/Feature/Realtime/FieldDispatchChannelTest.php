<?php

use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use App\Support\Authorization\TenantMemberAuthorizer;
use App\Support\Broadcast\TenantBroadcastAuthorization;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('canal field.dispatch autoriza operador com permissão de despacho', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);
    $tenantId = (string) tenant('id');

    $this->postJson('/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-tenant.'.$tenantId.'.field.dispatch',
    ])->assertOk();
});

test('canal field.dispatch recusa membro sem field.dispatch.view', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($user)->not->toBeNull();

    actingAsTenantUser($user);
    $tenantId = (string) tenant('id');

    $member = TenantMemberAuthorizer::ensureMember($user);
    $member->syncRoles([]);
    $member->syncPermissions(['cockpit.view']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(PermissionChecker::userCan($user, 'field.dispatch.view'))->toBeFalse()
        ->and(TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'field.dispatch.view'))->toBeFalse();
});
