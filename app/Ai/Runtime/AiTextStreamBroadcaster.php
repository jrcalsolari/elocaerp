<?php

namespace App\Ai\Runtime;

use App\Events\Realtime\AiMessageDelta;
use App\Models\AiConversation;
use Illuminate\Support\Str;
use Throwable;

/**
 * Agrupa os trechos de texto do modelo e transmite no canal da conversa em pedaços (não um evento por token).
 * Falha de transmissão nunca derruba o turno: a mensagem definitiva continua chegando normalmente.
 */
class AiTextStreamBroadcaster
{
    private string $buffer = '';

    private float $lastFlush;

    private bool $started = false;

    public readonly string $streamId;

    public function __construct(
        private readonly string $tenantId,
        private readonly string $conversationUuid,
        private readonly int $minChars = 24,
        private readonly float $maxDelaySeconds = 0.15,
    ) {
        $this->streamId = (string) Str::uuid();
        $this->lastFlush = microtime(true);
    }

    public static function forConversation(AiConversation $conversation): ?self
    {
        if (! tenancy()->initialized || ! config('ai_assistant.streaming', true) || ! $conversation->uuid) {
            return null;
        }

        return new self((string) tenant('id'), (string) $conversation->uuid);
    }

    public function push(string $delta): void
    {
        if ($delta === '') {
            return;
        }

        $this->buffer .= $delta;

        if (mb_strlen($this->buffer) >= $this->minChars || (microtime(true) - $this->lastFlush) >= $this->maxDelaySeconds) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->buffer === '') {
            return;
        }

        $this->send($this->buffer, ! $this->started);
        $this->started = true;
        $this->buffer = '';
        $this->lastFlush = microtime(true);
    }

    /**
     * Novo passo do modelo (ex.: depois de chamar ferramentas): o texto anterior era só anúncio e é descartado.
     */
    public function restart(): void
    {
        $this->buffer = '';
        $this->started = false;
    }

    private function send(string $delta, bool $reset): void
    {
        try {
            AiMessageDelta::dispatch($this->tenantId, $this->conversationUuid, $this->streamId, $delta, $reset);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
