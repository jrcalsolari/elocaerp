<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CockpitMetricsUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @param  array<int, array<string, mixed>>  $charts
     */
    public function __construct(
        public string $tenantId,
        public string $tabId,
        public array $widgets,
        public array $charts = [],
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}.cockpit"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'cockpit.metrics.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tabId' => $this->tabId,
            'widgets' => $this->widgets,
            'charts' => $this->charts,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
