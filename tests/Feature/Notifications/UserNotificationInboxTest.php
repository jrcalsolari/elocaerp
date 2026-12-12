<?php

use App\Events\Realtime\UserNotificationUpdated;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\UserNotificationInbox;
use Illuminate\Support\Facades\Event;

uses()->group('notifications');

it('redirects guests away from the notification inbox', function () {
    auth()->logout();

    $this->get(route('notifications.index'))
        ->assertRedirect(route('login'));
});

it('lists read and unread notifications and ignores an unknown filter', function () {
    $user = notificationUser();
    createNotification($user, [
        'title' => 'Chamado antigo',
        'body' => 'Já visto',
        'read_at' => now()->subHour(),
        'created_at' => now()->subHour(),
    ]);
    createNotification($user, [
        'title' => 'Chamado novo',
        'body' => 'Ainda não visto',
        'created_at' => now(),
    ]);

    $this->get(route('notifications.index', ['status' => 'qualquer']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Notifications/Index')
            ->where('filters.status', 'all')
            ->where('counts.unread', 1)
            ->where('counts.read', 1)
            ->where('counts.all', 2)
            ->has('notifications.data', 2)
            ->where('notifications.data.0.title', 'Chamado novo')
            ->where('notifications.data.0.unread', true)
            ->where('notifications.data.1.unread', false));
});

it('filters the inbox to unread notifications', function () {
    $user = notificationUser();
    createNotification($user, [
        'title' => 'Chamado antigo',
        'read_at' => now(),
    ]);
    createNotification($user, [
        'title' => 'Chamado novo',
    ]);

    $this->get(route('notifications.index', ['status' => 'unread']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.status', 'unread')
            ->has('notifications.data', 1)
            ->where('notifications.data.0.title', 'Chamado novo'));
});

it('returns only unread notifications in the bell feed', function () {
    $user = notificationUser();
    createNotification($user, [
        'title' => 'Lida',
        'read_at' => now(),
    ]);
    createNotification($user, [
        'title' => 'Não lida',
    ]);

    $this->getJson(route('notifications.feed'))
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Não lida')
        ->assertJsonPath('data.0.unread', true);
});

it('marks one notification as read and broadcasts the change', function () {
    Event::fake([UserNotificationUpdated::class]);

    $user = notificationUser();
    $notification = createNotification($user, ['title' => 'Chamado novo']);

    $this->postJson(route('notifications.read', $notification))
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(UserNotification::query()->find($notification->id)?->read_at)->not->toBeNull();

    Event::assertDispatched(UserNotificationUpdated::class, function (UserNotificationUpdated $event) use ($notification, $user) {
        return $event->userId === (string) $user->id
            && $event->notification['id'] === (string) $notification->id
            && $event->notification['unread'] === false;
    });

    $this->getJson(route('notifications.feed'))
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 0)
        ->assertJsonCount(0, 'data');
});

it('marks one notification as unread again from the inbox', function () {
    $user = notificationUser();
    $notification = createNotification($user, [
        'title' => 'Chamado lido',
        'read_at' => now()->subMinute(),
    ]);

    $this->post(route('notifications.mark-unread', $notification), [
        'status' => 'all',
        'page' => 1,
    ])->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Notifications/Index')
            ->where('counts.unread', 1)
            ->where('notifications.data.0.unread', true));

    expect(UserNotification::query()->find($notification->id)?->read_at)->toBeNull();
});

it('marks every unread notification as read', function () {
    Event::fake([UserNotificationUpdated::class]);

    $user = notificationUser();
    createNotification($user, ['title' => 'Uma']);
    createNotification($user, ['title' => 'Outra']);

    $this->postJson(route('notifications.mark-read'))
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(UserNotification::query()->where('tenant_member_id', $user->id)->whereNull('read_at')->count())->toBe(0);

    Event::assertDispatched(UserNotificationUpdated::class, function (UserNotificationUpdated $event) {
        return ($event->notification['all_read'] ?? false) === true;
    });
});

it('returns 404 when marking another member notification as read', function () {
    $other = User::query()->where('email', 'operador@gestaohub.test')->first();
    expect($other)->not->toBeNull();

    notificationUser($other);
    $foreign = createNotification($other, ['title' => 'Do operador']);

    notificationUser();

    $this->postJson(route('notifications.read', $foreign))
        ->assertNotFound();

    expect(UserNotification::query()->find($foreign->id)?->read_at)->toBeNull();

    $this->getJson(route('notifications.feed'))
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 0);
});

it('paginates the inbox past the first page', function () {
    $user = notificationUser();

    foreach (range(1, UserNotificationInbox::PER_PAGE + 1) as $index) {
        createNotification($user, [
            'title' => 'Aviso '.$index,
            'created_at' => now()->subMinutes(UserNotificationInbox::PER_PAGE + 2 - $index),
        ]);
    }

    $this->get(route('notifications.index', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('notifications.current_page', 2)
            ->has('notifications.data', 1)
            ->where('notifications.data.0.title', 'Aviso 1'));
});

/**
 * @param  array<string, mixed>  $overrides
 */
function notificationUser(?User $user = null): User
{
    $user = actingAsTenantUser($user);
    UserNotification::query()->where('tenant_member_id', $user->id)->delete();

    return $user;
}

function createNotification(User $user, array $overrides = []): UserNotification
{
    $readAt = $overrides['read_at'] ?? null;
    $createdAt = $overrides['created_at'] ?? null;
    unset($overrides['read_at'], $overrides['created_at']);

    $notification = UserNotification::query()->create(array_merge([
        'tenant_member_id' => $user->id,
        'event_key' => 'ticket.created',
        'title' => 'Notificação',
        'body' => 'Texto',
    ], $overrides));

    if ($readAt !== null || $createdAt !== null) {
        $notification->forceFill(array_filter([
            'read_at' => $readAt,
            'created_at' => $createdAt,
        ]))->save();
    }

    return $notification->fresh() ?? $notification;
}
