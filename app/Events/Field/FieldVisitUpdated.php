<?php

namespace App\Events\Field;

use App\Models\FieldVisit;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FieldVisitUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public FieldVisit $visit,
        public string $tenantId,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("tenant.{$this->tenantId}.field.dispatch")];
    }

    public function broadcastAs(): string
    {
        return 'field.visit.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->visit->id,
            'status' => $this->visit->status,
            'scheduled_at' => $this->visit->scheduled_at?->toIso8601String(),
            'commercial_document_id' => $this->visit->commercial_document_id,
        ];
    }
}
