<?php

namespace App\Events\Field;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FieldRouteOptimized implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ?string $technicianId,
        public string $date,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $tenantId = tenant('id');

        return [new PrivateChannel("tenant.{$tenantId}.lists")];
    }

    public function broadcastAs(): string
    {
        return 'field.route.optimized';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'technician_id' => $this->technicianId,
            'date' => $this->date,
        ];
    }
}
