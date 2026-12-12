<?php

namespace App\Models\Concerns;

use App\Events\Realtime\AvailabilityUpdated;

trait BroadcastsAvailabilityChanges
{
    protected static function bootBroadcastsAvailabilityChanges(): void
    {
        $fire = static function (): void {
            if (! tenancy()->initialized || ! tenant('id')) {
                return;
            }

            AvailabilityUpdated::dispatch((string) tenant('id'));
        };

        static::saved($fire);
        static::deleted($fire);
    }
}
