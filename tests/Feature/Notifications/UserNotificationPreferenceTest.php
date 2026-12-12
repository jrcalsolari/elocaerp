<?php

use App\Models\User;
use App\Models\UserNotificationMute;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;

uses()->group('notifications');

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('salva silêncio de notificação no meu perfil', function () {
    actingAsTenantUser();

    $user = auth()->user();
    TenantMemberAuthorizer::ensureMember($user);

    $this->patch(route('profile.notification-preferences.update'), [
        'muted_event_keys' => ['ticket.created'],
    ])->assertRedirect(route('profile.edit'));

    expect(UserNotificationMute::query()
        ->whereHas('tenantMember', fn ($q) => $q->where('id', $user->id))
        ->where('event_key', 'ticket.created')
        ->exists())->toBeTrue();
});

it('não permite silenciar evento fora do perfil', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();
    actingAsTenantUser($user);

    $this->patch(route('profile.notification-preferences.update'), [
        'muted_event_keys' => ['fiscal.document.authorized'],
    ])->assertRedirect(route('profile.edit'));

    expect(UserNotificationMute::query()
        ->whereHas('tenantMember', fn ($q) => $q->where('id', $user->id))
        ->where('event_key', 'fiscal.document.authorized')
        ->exists())->toBeFalse();
});
