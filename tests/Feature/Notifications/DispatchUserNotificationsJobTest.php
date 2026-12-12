<?php

use App\Events\Realtime\UserNotificationCreated;
use App\Jobs\Notifications\DispatchUserNotificationsJob;
use App\Models\Role;
use App\Models\RoleNotificationSubscription;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\UserNotificationInbox;
use App\Services\Notifications\UserNotifier;
use App\Services\Organization\TenantNotificationSettingService;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Tenancy\TenantUrl;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Event;

uses()->group('notifications');

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('grava notificação para perfil inscrito', function () {
    actingAsTenantUser();

    $tenantId = tenant('id');
    $actor = auth()->user();
    $recipient = User::factory()->create();
    $recipient->tenants()->attach($tenantId);

    app(TenantMemberSyncService::class)->upsertForTenant($tenantId, $recipient);
    $recipient->syncRoles(['admin']);

    $role = Role::query()->where('name', 'admin')->first();
    RoleNotificationSubscription::query()->updateOrCreate(
        ['role_id' => $role->id, 'event_key' => 'ticket.created'],
        [],
    );

    Event::fake([UserNotificationCreated::class]);

    (new DispatchUserNotificationsJob(
        $tenantId,
        'ticket.created',
        'Chamado aberto',
        'Teste',
        '/tickets/1',
        $actor->id,
    ))->handle(app(TenantNotificationSettingService::class));

    expect(UserNotification::query()->whereHas('tenantMember', fn ($q) => $q->where('id', $recipient->id))->count())->toBe(1);
});

it('link interno gerado fora do domínio da empresa vira caminho relativo; externo e app de campo ficam iguais', function () {
    actingAsTenantUser();
    config(['app.url' => 'https://gestaohuberp.com.br', 'tenancy.central_domains' => ['gestaohuberp.com.br']]);
    $tenantDomain = tenant()->domains()->value('domain');

    expect(TenantUrl::relative('https://gestaohuberp.com.br/commercial/rentals?status=active#x'))->toBe('/commercial/rentals?status=active#x')
        ->and(TenantUrl::relative("http://{$tenantDomain}/financial/titles"))->toBe('/financial/titles')
        ->and(TenantUrl::relative('https://docs.example.com/guia'))->toBe('https://docs.example.com/guia')
        ->and(TenantUrl::relative('locerp-field://visit/123'))->toBe('locerp-field://visit/123')
        ->and(TenantUrl::relative('mailto:suporte@example.com'))->toBe('mailto:suporte@example.com')
        ->and(TenantUrl::relative(''))->toBeNull()
        ->and(TenantUrl::absolute('https://gestaohuberp.com.br/commercial/rentals'))->toBe("https://{$tenantDomain}/commercial/rentals");
});

it('notificação criada na fila com o domínio central abre na empresa', function () {
    actingAsTenantUser();
    config(['app.url' => 'https://gestaohuberp.com.br', 'tenancy.central_domains' => ['gestaohuberp.com.br']]);
    $tenantId = tenant('id');
    $role = Role::query()->where('name', 'admin')->first();
    RoleNotificationSubscription::query()->updateOrCreate(['role_id' => $role->id, 'event_key' => 'ticket.created'], []);
    Event::fake([UserNotificationCreated::class]);

    app(UserNotifier::class)->dispatch('ticket.created', 'Chamado aberto', 'Teste', 'https://gestaohuberp.com.br/operation/tickets/1', null);
    UserNotification::query()->create(['tenant_member_id' => auth()->id(), 'event_key' => 'ticket.created', 'title' => 'Antiga', 'url' => 'https://gestaohuberp.com.br/financial/titles']);

    expect(UserNotification::query()->where('title', 'Chamado aberto')->value('url'))->toBe('/operation/tickets/1')
        ->and(collect(app(UserNotificationInbox::class)->unreadFeed(TenantMember::query()->findOrFail(auth()->id()))['data'])->pluck('url')->all())
        ->toContain('/financial/titles');
});
