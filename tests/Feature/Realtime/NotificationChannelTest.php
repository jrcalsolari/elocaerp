<?php

use App\Models\User;
use App\Support\Broadcast\TenantBroadcastAuthorization;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'notif']);
    $this->seed(DatabaseSeeder::class);
});

test('canal de notificações autoriza o próprio usuário do tenant', function () {
    $user = actingAsTenantUser();
    $tenantId = (string) tenant('id');

    expect(TenantBroadcastAuthorization::tenantMember($user, $tenantId))->toBeTrue()
        ->and(TenantBroadcastAuthorization::sameUser($user, (string) $user->id))->toBeTrue();

    $response = $this->postJson('/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-tenant.'.$tenantId.'.notifications.'.$user->id,
    ]);

    $response->assertOk();
});

test('canal de notificações recusa outro usuário do mesmo tenant', function () {
    $user = actingAsTenantUser();
    $other = User::factory()->create(['email_verified_at' => now()]);
    tenant()->users()->syncWithoutDetaching([$other->id]);

    expect(TenantBroadcastAuthorization::tenantMember($user, (string) tenant('id')))->toBeTrue()
        ->and(TenantBroadcastAuthorization::sameUser($user, (string) $other->id))->toBeFalse();
});

test('canal de notificações recusa tenant diferente', function () {
    $user = actingAsTenantUser();

    expect(TenantBroadcastAuthorization::tenantMember($user, 'outro'))->toBeFalse();
});
