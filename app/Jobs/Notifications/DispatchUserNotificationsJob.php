<?php

namespace App\Jobs\Notifications;

use App\Authorization\PermissionCatalog;
use App\Events\Realtime\UserNotificationCreated;
use App\Mail\AutomationAgentSummaryMail;
use App\Models\RoleNotificationSubscription;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserNotificationMute;
use App\Services\Organization\TenantNotificationSettingService;
use App\Support\Authorization\PermissionChecker;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class DispatchUserNotificationsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>|null  $channels  Canais desta entrega (in_app, email). Null respeita só a matriz do tenant.
     */
    public function __construct(
        public string $tenantId,
        public string $eventKey,
        public string $title,
        public string $body = '',
        public ?string $url = null,
        public ?string $actorUserId = null,
        public ?array $channels = null,
    ) {}

    public function handle(TenantNotificationSettingService $tenantNotificationSettings): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant) {
            return;
        }

        tenancy()->initialize($tenant);

        $wantsInApp = $this->wantsChannel('in_app', $tenantNotificationSettings);
        $wantsEmail = $this->wantsChannel('email', $tenantNotificationSettings);

        if (! $wantsInApp && ! $wantsEmail) {
            return;
        }

        $event = PermissionCatalog::notificationEvents()[$this->eventKey] ?? null;

        if ($event === null) {
            return;
        }

        $viewPermission = $event['view_permission'];
        $subscribedRoleIds = RoleNotificationSubscription::query()
            ->where('event_key', $this->eventKey)
            ->pluck('role_id')
            ->all();

        if ($subscribedRoleIds === []) {
            return;
        }

        $recipients = TenantMember::query()
            ->where('is_active', true)
            ->with('roles')
            ->get()
            ->filter(function (TenantMember $member) use ($subscribedRoleIds, $viewPermission) {
                if ($this->actorUserId !== null && $member->id === $this->actorUserId) {
                    return false;
                }

                if (UserNotificationMute::query()
                    ->where('tenant_member_id', $member->id)
                    ->where('event_key', $this->eventKey)
                    ->exists()) {
                    return false;
                }

                $user = User::query()->find($member->id);

                if (! $user) {
                    return false;
                }

                if (! PermissionChecker::userCan($user, $viewPermission)) {
                    return false;
                }

                $roleIds = $member->roles->pluck('id')->all();

                return count(array_intersect($roleIds, $subscribedRoleIds)) > 0;
            });

        $emailBody = $this->emailBody();

        foreach ($recipients as $member) {
            if ($wantsInApp) {
                $notification = UserNotification::query()->create([
                    'tenant_member_id' => $member->id,
                    'event_key' => $this->eventKey,
                    'title' => $this->title,
                    'body' => $this->body,
                    'url' => TenantUrl::relative($this->url),
                ]);

                event(new UserNotificationCreated(
                    tenantId: $this->tenantId,
                    userId: $member->id,
                    notification: [
                        'id' => $notification->id,
                        'title' => $notification->title,
                        'body' => $notification->body,
                        'url' => $notification->url,
                        'created_at' => $notification->created_at?->toIso8601String(),
                    ],
                ));
            }

            if ($wantsEmail) {
                $user = User::query()->find($member->id);
                $email = $user?->email;

                if (is_string($email) && $email !== '') {
                    Mail::to($email)->queue(new AutomationAgentSummaryMail(
                        mailTitle: $this->title,
                        mailBody: $emailBody,
                        actionUrl: TenantUrl::absolute($this->url),
                    ));
                }
            }
        }
    }

    private function wantsChannel(string $channel, TenantNotificationSettingService $settings): bool
    {
        if ($this->channels !== null) {
            return in_array($channel, $this->channels, true);
        }

        return $settings->enabled($this->eventKey, $channel);
    }

    private function emailBody(): string
    {
        $body = $this->body;
        if (mb_strlen($body) <= 2000) {
            return $body;
        }

        return mb_substr($body, 0, 1997).'… Ver o resumo completo no sistema.';
    }
}
