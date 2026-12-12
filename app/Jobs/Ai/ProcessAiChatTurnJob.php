<?php

declare(strict_types=1);

namespace App\Jobs\Ai;

use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Support\AiAssistantContext;
use App\Events\Realtime\AiChatTurnFailed;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiChatService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ProcessAiChatTurnJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $timeout;

    /**
     * Uma tentativa só: repetir um turno chamaria o modelo de novo (custo) e repetiria gravações já confirmadas.
     */
    public int $tries = 1;

    /**
     * @param  array<string, mixed>|null  $contextArray
     * @param  array<string, mixed>  $capabilityInput
     */
    public function __construct(
        public string $turn,
        public string $conversationId,
        public string $userId,
        public ?array $contextArray = null,
        public ?string $message = null,
        public bool $hideFromUi = false,
        public ?string $capabilityKey = null,
        public array $capabilityInput = [],
    ) {
        $this->timeout = (int) config('ai_assistant.timeout', 120) + 60;
    }

    public function handle(AiChatService $service): void
    {
        $user = User::query()->findOrFail($this->userId);
        $conversation = $service->loadConversation($user, $this->conversationId);

        $context = AiAssistantContext::fromArray($this->contextArray ?? $conversation->context);

        Auth::setUser($user);

        try {
            match ($this->turn) {
                'message' => $service->completeMessageTurn(
                    $conversation,
                    $user,
                    (string) $this->message,
                    $context,
                    $this->hideFromUi,
                ),
                'confirm' => $service->confirmPendingApprovals($conversation, $user, $context),
                'reject' => $service->rejectPendingApprovals($conversation),
                'capability' => $this->runCapability($service, $conversation, $user, $context),
                default => null,
            };
        } catch (Throwable $exception) {
            report($exception);
            $this->broadcastFailure($conversation->uuid);

            throw $exception;
        } finally {
            Auth::forgetUser();
        }
    }

    private function runCapability(AiChatService $service, AiConversation $conversation, User $user, AiAssistantContext $context): ?array
    {
        $capability = app(CopilotCapabilityRegistry::class)->find((string) $this->capabilityKey);

        if ($capability === null) {
            return null;
        }

        return $service->completeCapabilityTurn($conversation, $user, $capability, $this->capabilityInput, $context);
    }

    public function failed(?Throwable $exception): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        try {
            $user = User::query()->find($this->userId);

            if ($user === null) {
                return;
            }

            $conversation = app(AiChatService::class)->loadConversation($user, $this->conversationId);
            $this->broadcastFailure($conversation->uuid);
        } catch (Throwable $secondary) {
            report($secondary);
        }
    }

    private function broadcastFailure(string $conversationUuid): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        AiChatTurnFailed::dispatch(
            (string) tenant('id'),
            $conversationUuid,
            'Não foi possível concluir. Tente novamente.',
        );
    }
}
