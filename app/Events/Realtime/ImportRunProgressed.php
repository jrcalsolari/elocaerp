<?php

namespace App\Events\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Progresso de uma importação de cadastro (análise, simulação ou gravação). Payload pequeno:
 * a tela busca o estado completo do run quando a etapa muda.
 */
class ImportRunProgressed implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $tenantId,
        public string $runId,
        public string $phase,
        public int $processed,
        public ?int $total,
        public ?string $message,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}.imports.{$this->runId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'import.run.progressed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->runId,
            'phase' => $this->phase,
            'processed' => $this->processed,
            'total' => $this->total,
            'message' => $this->message,
        ];
    }
}
