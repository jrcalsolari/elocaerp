<?php

namespace App\Http\Controllers\Ai;

use App\Ai\Support\CockpitContextResolver;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Services\Ai\CockpitVoiceChatService;
use App\Services\Ai\ElevenLabsTimedSpeech;
use App\Services\Ai\VoiceSpeechTextFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CockpitVoiceController extends Controller
{
    public function startSession(Request $request, CockpitVoiceChatService $service): JsonResponse
    {
        $conversation = $service->startSession(Auth::user());

        return response()->json([
            'conversation' => $service->serializeConversation($conversation),
        ]);
    }

    public function showSession(AiConversation $conversation, CockpitVoiceChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);
        abort_unless($conversation->context_key === CockpitContextResolver::CONTEXT_KEY, 404);

        return response()->json([
            'conversation' => $service->serializeConversation($conversation->fresh('messages')),
        ]);
    }

    public function closeSession(AiConversation $conversation, CockpitVoiceChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);
        abort_unless($conversation->context_key === CockpitContextResolver::CONTEXT_KEY, 404);

        $service->closeSession($conversation);

        return response()->json(['ok' => true]);
    }

    public function turn(Request $request, CockpitVoiceChatService $service): JsonResponse
    {
        $validated = $request->validate([
            'conversation_id' => ['required', 'uuid'],
            'kind' => ['required', 'in:welcome,user'],
            'message' => ['nullable', 'string', 'max:8000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*.key' => ['required', 'string', 'max:500'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.mime' => ['nullable', 'string', 'max:120'],
            'files.*.size' => ['nullable', 'integer', 'min:0'],
        ]);

        $conversation = AiConversation::query()
            ->where('user_id', Auth::id())
            ->where('context_key', CockpitContextResolver::CONTEXT_KEY)
            ->where('status', 'active')
            ->findOrFail($validated['conversation_id']);

        if ($validated['kind'] === 'welcome') {
            return response()->json($service->processWelcome($conversation, Auth::user()));
        }

        try {
            return response()->json(
                $service->processUserTurn($conversation, Auth::user(), (string) ($validated['message'] ?? ''), $validated['files'] ?? []),
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'conversation' => $service->serializeConversation($conversation->fresh('messages')),
            ], 422);
        }
    }

    public function confirm(AiConversation $conversation, CockpitVoiceChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);
        abort_unless($conversation->context_key === CockpitContextResolver::CONTEXT_KEY, 404);

        try {
            return response()->json($service->confirmPendingApprovals($conversation, Auth::user()));
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Não foi possível confirmar a ação. Tente novamente.',
                'conversation' => $service->serializeConversation($conversation->fresh('messages')),
            ], 422);
        }
    }

    public function reject(AiConversation $conversation, CockpitVoiceChatService $service): JsonResponse
    {
        abort_unless($conversation->user_id === Auth::id(), 403);
        abort_unless($conversation->context_key === CockpitContextResolver::CONTEXT_KEY, 404);

        return response()->json($service->rejectPendingApprovals($conversation));
    }

    public function tts(Request $request, ElevenLabsTimedSpeech $speech): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:5000'],
        ]);

        try {
            return response()->json($speech->synthesize($validated['text']));
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'error' => 'Não foi possível sintetizar áudio.',
                'fallback_text' => $validated['text'],
                'spoken_text' => app(VoiceSpeechTextFormatter::class)->format($validated['text']),
            ], 422);
        }
    }
}
