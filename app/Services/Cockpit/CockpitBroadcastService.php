<?php

namespace App\Services\Cockpit;

use App\Events\Realtime\CockpitMetricsUpdated;

class CockpitBroadcastService
{
    public function __construct(
        private readonly CockpitTabRegistry $registry,
    ) {}

    public function dispatchTab(?string $tabId = null): void
    {
        if (! tenancy()->initialized || config('broadcasting.default') !== 'pusher') {
            return;
        }

        $tabId = $tabId ?: 'geral';

        if (! $this->registry->isTabAccessible($tabId)) {
            return;
        }

        $payload = $this->registry->metrics($tabId);

        CockpitMetricsUpdated::dispatch(
            tenant('id'),
            $tabId,
            $payload['widgets'] ?? [],
            $payload['charts'] ?? [],
        );
    }
}
