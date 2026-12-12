<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Trecho da resposta do copiloto enquanto ela é escrita (streaming). A mensagem definitiva chega depois
 * em ai.message.sent e substitui o rascunho.
 */
class AiMessageDelta implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $tenantId,
        public string $conversationUuid,
        public string $streamId,
        public string $delta,
        public bool $reset = false,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("tenant.{$this->tenantId}.ai.{$this->conversationUuid}")];
    }

    public function broadcastAs(): string
    {
        return 'ai.message.delta';
    }

    /**
     * @return array{stream_id: string, delta: string, reset: bool}
     */
    public function broadcastWith(): array
    {
        return ['stream_id' => $this->streamId, 'delta' => $this->delta, 'reset' => $this->reset];
    }
}
