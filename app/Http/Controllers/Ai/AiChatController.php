<?php

namespace App\Http\Controllers\Ai;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Contracts\ProvidesCapabilityOptions;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\RunCopilotCapabilityRequest;
use App\Jobs\Ai\ProcessAiChatTurnJob;
use App\Models\AiConversation;
use App\Services\Ai\AiChatService;
use App\Support\Runtime\LambdaRuntime;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Transcription;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiChatController extends Controller
{
    public function conversations(Request $request, AiChatService $service, ScreenAgentRegistry $agents): JsonResponse
    {
        $validated = $request->validate([
            'context' => ['nullable', 'array'],
        ]);

        $context = AiAssistantContext::fromArray($validated['context'] ?? null);
        $items = $service->listConversations(Auth::user(), $context)
            ->map(fn (AiConversation $conversation) => $service->serializeConversationSummary($conversation));

        return response()->json([
            'conversations' => $items,
            'agent' => $agents->summaryForContext($context),
            'capabilities' => app(CopilotCapabilityRegistry::class)->forPanel(Auth::user(), $context),
        ]);
    }

    public function createConversation(Request $request, AiChatService $service): JsonResponse
    {
        $validated = $request->validate([
            'context' => ['nullable', 'array'],
            'reuse' => ['sometimes', 'boolean'],
        ]);

        $context = AiAssistantContext::fromArray($validated['context'] ?? null);
        // reuse: abre a conversa ativa da tela (ou cria) antes do 1º turno, para a tela já ouvir o streaming.
        $conversation = ($validated['reuse'] ?? false)
            ? $service->findOrCreateConversation(Auth::user(), $context)
            : $service->createConversation(Auth::user(), $context);

        return response()->json([
            'conversation' => $service->serializeConversation($conversation),
        ]);
    }

    public function showConversation(AiConversation $conversation, AiChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);

        $conversation->load('messages');

        return response()->json([
            'conversation' => $service->serializeConversation($conversation),
        ]);
    }

    public function store(Request $request, AiChatService $service): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'uuid', 'exists:ai_conversations,id'],
            'context' => ['nullable', 'array'],
            'ui_hidden' => ['sometimes', 'boolean'],
        ]);

        $context = AiAssistantContext::fromArray($validated['context'] ?? null);
        $user = Auth::user();

        if (! empty($validated['conversation_id'])) {
            $conversation = AiConversation::query()
                ->where('user_id', $user->id)
                ->findOrFail($validated['conversation_id']);
        } else {
            $conversation = $service->findOrCreateConversation($user, $context);
        }

        $hideFromUi = (bool) ($validated['ui_hidden'] ?? false);

        if (LambdaRuntime::isLambda()) {
            $conversation = $service->stageIncomingUserMessage(
                $conversation,
                $validated['message'],
                $context,
                $hideFromUi,
            );

            ProcessAiChatTurnJob::dispatch(
                turn: 'message',
                conversationId: $conversation->id,
                userId: $user->id,
                contextArray: $context->toArray(),
                message: $validated['message'],
                hideFromUi: $hideFromUi,
            );

            return response()->json([
                'conversation' => $service->serializeConversation($conversation),
                'pending' => true,
            ], 202);
        }

        $result = $service->processMessage(
            $conversation,
            $user,
            $validated['message'],
            $context,
            hideFromUi: $hideFromUi,
        );

        return response()->json([
            'conversation' => $service->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ]);
    }

    /**
     * Escolhas determinísticas de uma ferramenta (simulações aplicáveis, sugestões de investigação) — sem IA.
     */
    public function capabilityOptions(Request $request, string $capability, CopilotCapabilityRegistry $capabilities): JsonResponse
    {
        $validated = $request->validate(['context' => ['nullable', 'array']]);
        $definition = $capabilities->find($capability) ?? abort(404);
        $context = AiAssistantContext::fromArray($validated['context'] ?? null);
        $availability = $capabilities->availabilityFor($definition, Auth::user(), $context);

        abort_unless($availability->available, 403, (string) $availability->reason);

        return response()->json([
            'options' => $definition instanceof ProvidesCapabilityOptions
                ? $definition->options(Auth::user(), CapabilityScope::fromContext($context))
                : [],
        ]);
    }

    /**
     * Executa uma ferramenta da barra do copiloto como intenção estruturada (não como prompt digitado).
     */
    public function runCapability(RunCopilotCapabilityRequest $request, string $capability, AiChatService $service, CopilotCapabilityRegistry $capabilities): JsonResponse
    {
        $definition = $request->capability() ?? abort(404);
        $context = AiAssistantContext::fromArray($request->contextPayload());
        $user = Auth::user();
        $availability = $capabilities->availabilityFor($definition, $user, $context);

        abort_unless($availability->available, 403, (string) $availability->reason);

        $conversationId = $request->validated('conversation_id');
        $conversation = $conversationId
            ? AiConversation::query()->where('user_id', $user->id)->findOrFail($conversationId)
            : $service->findOrCreateConversation($user, $context);

        $input = $request->capabilityInput();
        $conversation = $service->stageCapabilityMessage($conversation, $definition, $input, $context);

        if (LambdaRuntime::isLambda()) {
            ProcessAiChatTurnJob::dispatch(
                turn: 'capability',
                conversationId: $conversation->id,
                userId: $user->id,
                contextArray: $context->toArray(),
                capabilityKey: $definition->key(),
                capabilityInput: $input,
            );

            return response()->json([
                'conversation' => $service->serializeConversation($conversation),
                'pending' => true,
            ], 202);
        }

        $result = $service->completeCapabilityTurn($conversation, $user, $definition, $input, $context);

        return response()->json([
            'conversation' => $service->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ]);
    }

    public function confirm(AiConversation $conversation, AiChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);

        $context = AiAssistantContext::fromArray($conversation->context);
        $user = Auth::user();

        if (LambdaRuntime::isLambda()) {
            ProcessAiChatTurnJob::dispatch(
                turn: 'confirm',
                conversationId: $conversation->id,
                userId: $user->id,
                contextArray: $context->toArray(),
            );

            $conversation->load('messages');

            return response()->json([
                'conversation' => $service->serializeConversation($conversation),
                'pending' => true,
            ], 202);
        }

        $result = $service->confirmPendingApprovals($conversation, $user, $context);

        return response()->json([
            'conversation' => $service->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ]);
    }

    public function reject(AiConversation $conversation, Request $request, AiChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);

        $user = Auth::user();

        if (LambdaRuntime::isLambda()) {
            ProcessAiChatTurnJob::dispatch(
                turn: 'reject',
                conversationId: $conversation->id,
                userId: $user->id,
            );

            $conversation->load('messages');

            return response()->json([
                'conversation' => $service->serializeConversation($conversation),
                'pending' => true,
            ], 202);
        }

        $result = $service->rejectPendingApprovals($conversation);

        return response()->json([
            'conversation' => $service->serializeConversation($result['conversation']),
            'ui_actions' => $result['ui_actions'],
        ]);
    }

    public function transcribe(Request $request): JsonResponse
    {
        $request->validate([
            'audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mpeg,audio/mp4,audio/wav,video/webm'],
        ]);

        $disk = UserFileStorage::name();
        $path = $request->file('audio')->store('ai-transcriptions', $disk);

        try {
            $transcript = AiUsageContext::scope(
                ['source' => AiUsageSource::Transcription, 'screen_key' => (string) $request->input('route', '') ?: null],
                fn () => Transcription::fromStorage($path, $disk)->generate(),
            );
        } catch (\Throwable $exception) {
            return response()->json(['message' => 'Não foi possível transcrever o áudio.'], 422);
        } finally {
            Storage::disk($disk)->delete($path);
        }

        return response()->json([
            'text' => (string) $transcript,
        ]);
    }

    public function stream(Request $request): StreamedResponse
    {
        return response()->stream(function () {
            echo "data: [STUB] streaming response\n\n";
        }, 200, ['Content-Type' => 'text/event-stream']);
    }
}
