<?php

namespace App\Services\Ai;

use App\Ai\Agents\CockpitCopilotAgent;
use App\Ai\Runtime\AgentKernel;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitContextResolver;
use App\Ai\Support\CockpitToolRegistry;
use App\Ai\Support\ConversationEntityStore;
use App\Ai\Support\Files\ConversationFiles;
use App\Events\Realtime\AiMessageSent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

class CockpitVoiceChatService
{
    public function __construct(
        private readonly CockpitContextResolver $contextResolver,
        private readonly ConversationCompactor $compactor,
        private readonly AiPendingApprovalService $pendingApprovals,
        private readonly AiChatService $chatService,
        private readonly ConversationEntityStore $entityStore,
    ) {}

    public function startSession(User $user): AiConversation
    {
        $contextKey = CockpitContextResolver::CONTEXT_KEY;

        AiConversation::query()
            ->where('user_id', $user->id)
            ->where('context_key', $contextKey)
            ->where('status', 'active')
            ->update(['status' => 'archived']);

        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => $this->contextResolver->agentName(),
            'context_key' => $contextKey,
            'context' => ['route' => 'cockpit.index'],
            'status' => 'active',
            'pending_approvals' => null,
        ]);
    }

    public function closeSession(AiConversation $conversation): void
    {
        $conversation->update(['status' => 'archived']);
    }

    /**
     * @return array{conversation: array<string, mixed>, text: string, status: string}
     */
    public function processWelcome(AiConversation $conversation, User $user): array
    {
        $text = $this->contextResolver->buildWelcomeMessage($user);
        $assistant = $this->addMessage($conversation, 'assistant', $text);
        $this->broadcastMessage($conversation, $assistant);

        $this->logTurn($conversation, $user, kind: 'welcome', question: null, answer: $text);

        return [
            'conversation' => $this->serializeConversation($conversation->fresh('messages')),
            'text' => $text,
            'status' => 'completed',
        ];
    }

    /**
     * @return array{conversation: array<string, mixed>, status: string, invocation_id?: string}
     */
    /**
     * @param  list<array{key: string, name: string, mime?: string|null, size?: int|null}>  $files  arquivos já enviados ao bucket temporário
     */
    public function processUserTurn(AiConversation $conversation, User $user, string $message, array $files = []): array
    {
        $message = trim($message);

        if ($message === '' && $files === []) {
            throw new \InvalidArgumentException('Mensagem vazia.');
        }

        if (is_array($conversation->pending_approvals) && $conversation->pending_approvals !== []) {
            throw new \InvalidArgumentException('Há uma ação pendente de confirmação. Confirme ou cancele antes de continuar.');
        }

        if (! app(AgentKernel::class)->withinMonthlyLimit()) {
            throw new \InvalidArgumentException('O limite mensal de uso da IA da empresa foi atingido. Fale com o administrador para ampliar o limite.');
        }

        if ($files !== []) {
            $attached = app(ConversationFiles::class)->attach($conversation, $files);
            $list = implode(', ', array_map(fn (array $file) => "{$file['id']} \"{$file['name']}\"", $attached));
            $message = trim(($message !== '' ? $message : 'Enviei um arquivo. Veja do que se trata e me diga o que dá para fazer com ele.')."\n[Arquivos enviados: {$list}]");
            $conversation->refresh();
        }

        $this->addMessage($conversation, 'user', $message);
        $this->compactor->compact($conversation->fresh());
        $conversation->refresh();

        $this->logTurn($conversation, $user, kind: 'user', question: $message, answer: null);

        $invocationId = (string) Str::uuid();
        $tenantId = tenant('id');
        $conversationId = $conversation->id;

        dispatch(function () use ($conversationId, $user, $message, $tenantId): void {
            $tenant = Tenant::query()->find($tenantId);

            if ($tenant) {
                tenancy()->initialize($tenant);
            }

            try {
                $conversation = AiConversation::query()->findOrFail($conversationId);
                app(CockpitVoiceChatService::class)->runAgentStream($conversation, $user, $message);
            } finally {
                if (tenancy()->initialized) {
                    tenancy()->end();
                }
            }
        })->afterResponse();

        return [
            'conversation' => $this->serializeConversation($conversation->fresh('messages')),
            'status' => 'processing',
            'invocation_id' => $invocationId,
        ];
    }

    /**
     * @return array{conversation: array<string, mixed>, ui_actions: array<int, mixed>}
     */
    public function confirmPendingApprovals(AiConversation $conversation, User $user): array
    {
        $context = AiAssistantContext::fromArray($conversation->context ?? ['route' => 'cockpit.index']);
        $result = $this->chatService->confirmPendingApprovals($conversation, $user, $context);

        return [
            'conversation' => $this->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ];
    }

    /**
     * @return array{conversation: array<string, mixed>, ui_actions: array<int, mixed>}
     */
    public function rejectPendingApprovals(AiConversation $conversation): array
    {
        $result = $this->chatService->rejectPendingApprovals($conversation);

        return [
            'conversation' => $this->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ];
    }

    public function runAgentStream(AiConversation $conversation, User $user, string $message): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $agent = new CockpitCopilotAgent(
            user: $user,
            conversation: $conversation,
            contextResolver: $this->contextResolver,
            toolRegistry: app(CockpitToolRegistry::class),
            compactor: $this->compactor,
            summaryBlock: $this->compactor->summaryBlock($conversation),
            conversationMessages: $this->compactor->historyForAgent($conversation),
        );

        $channel = new PrivateChannel('tenant.'.tenant('id').'.ai.'.$conversation->uuid);
        $toolTrace = [];
        $attachments = [];
        $context = AiAssistantContext::fromArray($conversation->context ?? ['route' => 'cockpit.index']);

        $kernel = app(AgentKernel::class);
        ['provider' => $provider, 'model' => $model] = $kernel->modelFor(AgentKernel::ROLE_ORCHESTRATOR);
        $startedAt = hrtime(true);

        try {
            $stream = $agent->broadcastNow(
                $message,
                $channel,
                provider: $provider,
                model: $model,
            );

            foreach ($stream as $event) {
                if ($event instanceof ToolCall) {
                    $toolTrace[] = [
                        'type' => 'call',
                        'tool' => $event->toolCall->name,
                        'arguments' => $event->toolCall->arguments,
                    ];
                }

                if ($event instanceof ToolResult) {
                    if ($event->toolResult->name === 'LookupPartnersTool' && $event->successful) {
                        $this->entityStore->rememberPartnerFromLookup(
                            $conversation,
                            $event->toolResult->result,
                        );
                        $conversation->refresh();
                    }

                    if ($event->successful) {
                        $attachments = [...$attachments, ...$this->attachmentsFrom($event->toolResult->result)];
                    }

                    $toolTrace[] = [
                        'type' => 'result',
                        'tool' => $event->toolResult->name,
                        'successful' => $event->successful,
                        'error' => $event->error,
                        'result' => $this->truncateForLog($event->toolResult->result),
                    ];
                }
            }

            $completed = new StreamedAgentResponse(
                $stream->invocationId,
                $stream->events,
                new Meta(provider: $provider, model: $model),
            );

            $kernel->record(
                $agent,
                AgentKernel::ROLE_ORCHESTRATOR,
                $provider,
                $model,
                $completed->usage,
                count(array_filter($toolTrace, fn (array $entry) => $entry['type'] === 'call')),
                $completed->hasPendingApprovals() ? 'pending_approval' : 'ok',
                (int) round((hrtime(true) - $startedAt) / 1_000_000),
                ['conversation_id' => $conversation->id, 'user_id' => $user->id],
            );

            $conversation->refresh();
            $hasDelegatedPending = is_array($conversation->pending_approvals)
                && $conversation->pending_approvals !== [];

            if ($completed->hasPendingApprovals() || $hasDelegatedPending) {
                if ($completed->hasPendingApprovals()) {
                    $resolved = $this->pendingApprovals->resolveFromAgentResponse(
                        $completed,
                        $conversation->context,
                        $context,
                    );
                    $pending = $resolved['pending'];
                    $conversation->update(['pending_approvals' => $pending]);
                    $text = $resolved['text'];
                    $actions = $resolved['actions'];
                    $metadata = $resolved['metadata'];
                } else {
                    $pending = $conversation->pending_approvals;
                    $text = trim($completed->text ?: ($stream->text ?? ''))
                        ?: ($pending[0]['message'] ?? 'Revise os dados e confirme para continuar.');
                    $actions = [
                        'requires_confirmation' => true,
                        'pending_approvals' => $pending,
                    ];
                    $metadata = [
                        'preview' => $pending[0]['preview'] ?? null,
                        'confirmation_only' => true,
                    ];
                }

                $assistant = $this->addMessage(
                    $conversation->fresh(),
                    'assistant',
                    $text,
                    $actions,
                    $attachments === [] ? $metadata : [...(array) $metadata, 'attachments' => $attachments],
                );
            } else {
                $text = trim($completed->text ?: ($stream->text ?? ''));

                if ($text === '') {
                    $text = 'Desculpe, não consegui formular uma resposta.';
                }

                $assistant = $this->addMessage($conversation->fresh(), 'assistant', $text, metadata: array_filter([
                    'stream' => true,
                    'usage' => $completed->usage?->toArray(),
                    'attachments' => $attachments ?: null,
                ], fn ($value) => $value !== null));
            }

            $this->broadcastMessage($conversation->fresh(), $assistant);

            $this->logTurn(
                $conversation->fresh(),
                $user,
                kind: 'assistant',
                question: $message,
                answer: $text,
                tools: $toolTrace,
                usage: $completed->usage?->toArray(),
            );
        } catch (\Throwable $exception) {
            report($exception);

            $kernel->record(
                $agent,
                AgentKernel::ROLE_ORCHESTRATOR,
                $provider,
                $model,
                null,
                0,
                'error',
                (int) round((hrtime(true) - $startedAt) / 1_000_000),
                ['conversation_id' => $conversation->id, 'user_id' => $user->id],
            );

            $fallback = 'Ocorreu um erro ao processar sua pergunta. Tente novamente.';

            $assistant = $this->addMessage(
                $conversation->fresh(),
                'assistant',
                $fallback,
            );

            $this->broadcastMessage($conversation->fresh(), $assistant);

            $this->logTurn(
                $conversation->fresh(),
                $user,
                kind: 'error',
                question: $message,
                answer: $fallback,
                tools: $toolTrace,
                error: $exception->getMessage(),
            );
        }
    }

    /**
     * Botões que as tools pedem para mostrar na tela (download de arquivo, abrir tela/relatório).
     *
     * @return list<array<string, mixed>>
     */
    private function attachmentsFrom(mixed $result): array
    {
        $decoded = is_string($result) ? json_decode($result, true) : (is_array($result) ? $result : null);
        $attachment = is_array($decoded) ? ($decoded['attachment'] ?? null) : null;

        if (! is_array($attachment) || ! in_array($attachment['type'] ?? null, ['download', 'open_screen', 'open_report'], true)) {
            return [];
        }

        return [$attachment];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $tools
     * @param  array<string, mixed>|null  $usage
     */
    private function logTurn(
        AiConversation $conversation,
        User $user,
        string $kind,
        ?string $question,
        ?string $answer,
        ?array $tools = null,
        ?array $usage = null,
        ?string $error = null,
    ): void {
        if (! config('ai_assistant.cockpit.log_turns', false)) {
            return;
        }

        Log::info('cockpit.voice.agent.turn', array_filter([
            'kind' => $kind,
            'tenant_id' => tenancy()->initialized ? tenant('id') : null,
            'conversation_id' => $conversation->id,
            'conversation_uuid' => $conversation->uuid,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'question' => $question,
            'answer' => $answer,
            'tools' => $tools !== [] ? $tools : null,
            'usage' => $usage,
            'error' => $error,
            'provider' => (config('ai_assistant.cockpit.provider') ?: config('ai_assistant.provider')),
            'model' => (config('ai_assistant.cockpit.model') ?: config('ai_assistant.model')),
        ], fn ($value) => $value !== null));
    }

    private function truncateForLog(mixed $value, int $limit = 2000): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (mb_strlen($value) <= $limit) {
            return $value;
        }

        return mb_substr($value, 0, $limit).'… [truncado]';
    }

    public function addMessage(
        AiConversation $conversation,
        string $role,
        string $content,
        ?array $actions = null,
        ?array $metadata = null,
    ): AiMessage {
        return $conversation->messages()->create([
            'role' => $role,
            'content' => $content,
            'actions' => $actions,
            'metadata' => $metadata,
        ]);
    }

    protected function broadcastMessage(AiConversation $conversation, AiMessage $message): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        AiMessageSent::dispatch(tenant('id'), $conversation->uuid, $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeConversation(AiConversation $conversation): array
    {
        $conversation->loadMissing('messages');

        return [
            'id' => $conversation->id,
            'uuid' => $conversation->uuid,
            'title' => $conversation->title,
            'context_key' => $conversation->context_key,
            'status' => $conversation->status,
            'pending_approvals' => $conversation->pending_approvals,
            'messages' => $conversation->messages->sortBy('created_at')->values()->map(fn (AiMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'actions' => $message->actions,
                'metadata' => $message->metadata,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
