<?php

namespace App\Services\Notifications;

use App\Jobs\Notifications\DispatchUserNotificationsJob;
use App\Support\Tenancy\TenantUrl;

class UserNotifier
{
    /**
     * @param  list<string>|null  $channels
     */
    public function dispatch(
        string $eventKey,
        string $title,
        string $body = '',
        ?string $url = null,
        ?string $actorUserId = null,
        ?array $channels = null,
    ): void {
        $tenantId = tenant('id');

        if (! $tenantId) {
            return;
        }

        $url = TenantUrl::relative($url);

        if (app()->runningUnitTests()) {
            DispatchUserNotificationsJob::dispatchSync(
                (string) $tenantId,
                $eventKey,
                $title,
                $body,
                $url,
                $actorUserId,
                $channels,
            );

            return;
        }

        DispatchUserNotificationsJob::dispatch(
            (string) $tenantId,
            $eventKey,
            $title,
            $body,
            $url,
            $actorUserId,
            $channels,
        )->afterCommit();
    }
}
