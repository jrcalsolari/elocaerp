<?php

namespace App\Events\Realtime;

use App\Models\AiMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AiMessageSent implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $tenantId,
        public string $conversationUuid,
        public AiMessage $message,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}.ai.{$this->conversationUuid}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ai.message.sent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $conversation = $this->message->relationLoaded('conversation')
            ? $this->message->conversation
            : $this->message->conversation()->first();

        return [
            'message' => [
                'id' => $this->message->id,
                'role' => $this->message->role,
                'content' => $this->message->content,
                'actions' => $this->message->actions,
                'metadata' => $this->message->metadata,
                'created_at' => $this->message->created_at?->toIso8601String(),
            ],
            'pending_approvals' => $conversation?->pending_approvals,
        ];
    }
}
