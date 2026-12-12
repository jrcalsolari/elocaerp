<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FiscalDocumentUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $tenantId,
        public string $documentId,
        public string $status,
        public ?string $accessKey = null,
        public ?string $statusMessage = null,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}.fiscal"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'fiscal.document.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'documentId' => $this->documentId,
            'status' => $this->status,
            'access_key' => $this->accessKey,
            'status_message' => $this->statusMessage,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
