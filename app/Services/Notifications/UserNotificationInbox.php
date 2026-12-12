<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Events\Realtime\UserNotificationUpdated;
use App\Models\TenantMember;
use App\Models\UserNotification;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class UserNotificationInbox
{
    public const PER_PAGE = 20;

    public function paginate(TenantMember $member, string $status): LengthAwarePaginator
    {
        return $this->scoped($member, $status)
            ->paginate(self::PER_PAGE)
            ->through(fn (UserNotification $row) => $this->present($row));
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{unread_count: int}}
     */
    public function unreadFeed(TenantMember $member): array
    {
        $unread = $this->scoped($member, 'unread');

        return [
            'data' => (clone $unread)
                ->limit(self::PER_PAGE)
                ->get()
                ->map(fn (UserNotification $row) => $this->present($row))
                ->values()
                ->all(),
            'meta' => [
                'unread_count' => (clone $unread)->count(),
            ],
        ];
    }

    /**
     * @return array{all: int, unread: int, read: int}
     */
    public function counts(TenantMember $member): array
    {
        $base = UserNotification::query()->where('tenant_member_id', $member->id);

        return [
            'all' => (clone $base)->count(),
            'unread' => (clone $base)->whereNull('read_at')->count(),
            'read' => (clone $base)->whereNotNull('read_at')->count(),
        ];
    }

    public function markRead(TenantMember $member, UserNotification $notification): void
    {
        if ($notification->read_at !== null) {
            return;
        }

        $notification->forceFill(['read_at' => now()])->save();

        $this->broadcast($member, $this->present($notification));
    }

    public function markUnread(TenantMember $member, UserNotification $notification): void
    {
        if ($notification->read_at === null) {
            return;
        }

        $notification->forceFill(['read_at' => null])->save();

        $this->broadcast($member, $this->present($notification));
    }

    public function markAllRead(TenantMember $member): void
    {
        $updated = UserNotification::query()
            ->where('tenant_member_id', $member->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($updated < 1) {
            return;
        }

        $this->broadcast($member, ['all_read' => true]);
    }

    /**
     * @return Builder<UserNotification>
     */
    private function scoped(TenantMember $member, string $status): Builder
    {
        $query = UserNotification::query()
            ->where('tenant_member_id', $member->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        return $query;
    }

    /**
     * @return array{id: string, title: string, body: ?string, url: ?string, created_at: ?string, unread: bool}
     */
    private function present(UserNotification $row): array
    {
        return [
            'id' => (string) $row->id,
            'title' => $row->title,
            'body' => $row->body,
            'url' => TenantUrl::relative($row->url),
            'created_at' => $row->created_at?->toIso8601String(),
            'unread' => $row->read_at === null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function broadcast(TenantMember $member, array $payload): void
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId) && ! is_int($tenantId)) {
            return;
        }

        event(new UserNotificationUpdated(
            tenantId: (string) $tenantId,
            userId: (string) $member->id,
            notification: $payload,
        ));
    }
}
