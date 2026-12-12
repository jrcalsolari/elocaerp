<?php

declare(strict_types=1);

namespace App\Jobs\Construtor;

use App\Events\Realtime\ConstrutorMessageSent;
use App\Models\ConstrutorConversation;
use App\Models\ConstrutorMessage;
use App\Models\ConstrutorPage;
use App\Models\User;
use App\Services\Construtor\ConstrutorAgentRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Turno do agente do Construtor fora do request HTTP (Lambda: API Gateway corta em ~30s).
 * O estúdio acompanha pelos eventos de progresso e recebe a resposta por broadcast.
 */
class RunConstrutorAgentJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $pageId,
        public string $userId,
        public string $conversationId,
        public string $message,
        public array $options = [],
    ) {
        $this->timeout = (int) config('construtor.agent.timeout', 240) * 3 + 60;
    }

    public function handle(ConstrutorAgentRunner $runner): void
    {
        $runner->run(
            ConstrutorPage::query()->findOrFail($this->pageId),
            User::query()->findOrFail($this->userId),
            ConstrutorConversation::query()->findOrFail($this->conversationId),
            $this->message,
            $this->options,
        );
    }

    /**
     * O job morreu antes de responder (timeout, memória): libera a tela e avisa o estúdio.
     */
    public function failed(?Throwable $exception): void
    {
        $runId = (string) ($this->options['run_id'] ?? '');
        ConstrutorAgentRunner::release($this->pageId, $runId);

        $message = ConstrutorMessage::query()->create([
            'conversation_id' => $this->conversationId,
            'role' => 'assistant',
            'content' => 'A geração foi interrompida antes de terminar. Nada foi alterado na tela; tente pedir em partes menores.',
            'metadata' => ['applied' => false, 'mode' => 'build', 'run_id' => $runId, 'errors' => array_filter([$exception?->getMessage()])],
        ]);

        if (tenancy()->initialized && tenant('id')) {
            try {
                ConstrutorMessageSent::dispatch(tenant('id'), $this->pageId, $message);
            } catch (Throwable) {
                // Sem realtime o estúdio recupera a resposta pelo status do turno.
            }
        }
    }
}
