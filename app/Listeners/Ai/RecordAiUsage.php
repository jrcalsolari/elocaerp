<?php

namespace App\Listeners\Ai;

use App\Ai\Usage\AiUsageContext;
use App\Ai\Usage\AiUsageRecorder;
use App\Enums\AiUsageOperation;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\AudioGenerated;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\ImageGenerated;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\Reranked;
use Laravel\Ai\Events\StreamingAgent;
use Laravel\Ai\Events\TranscriptionGenerated;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Responses\Data\Usage;
use ReflectionClass;
use Stringable;
use Throwable;

/**
 * Fonte única do log de uso de IA: toda chamada feita pelo SDK (agentes, streaming, embeddings, transcrição,
 * voz, imagem, reordenação) dispara um evento que vira um registro em ai_usage_events + textos em ai_usage_payloads.
 */
class RecordAiUsage
{
    private const TOOL_RESULT_LIMIT = 20_000;

    /** @var array<string, int|float> início de cada invocação em andamento (hrtime) */
    private static array $startedAt = [];

    public function __construct(
        private readonly AiUsageRecorder $recorder,
    ) {}

    public function handlePromptingAgent(PromptingAgent $event): void
    {
        self::$startedAt[$event->invocationId] = hrtime(true);
    }

    public function handleStreamingAgent(StreamingAgent $event): void
    {
        self::$startedAt[$event->invocationId] = hrtime(true);
    }

    public function handleAgentPrompted(AgentPrompted $event): void
    {
        $this->recordAgentResponse($event);
    }

    /**
     * O dispatcher não entrega eventos aos ouvintes da classe pai: o streaming precisa do próprio handler.
     */
    public function handleAgentStreamed(AgentStreamed $event): void
    {
        $this->recordAgentResponse($event);
    }

    private function recordAgentResponse(AgentPrompted $event): void
    {
        $response = $event->response;
        $prompt = $event->prompt;
        $steps = collect($response->steps ?? []);

        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'parent_invocation_id' => $prompt->parentInvocationId,
            'operation' => AiUsageOperation::Text,
            'provider' => $response->meta->provider ?? $prompt->provider->name(),
            'model' => $response->meta->model ?? $prompt->model,
            'requested_model' => $prompt->model,
            'agent' => $this->agentName($prompt->agent),
            'status' => $response->hasPendingApprovals() ? 'pending_approval' : 'ok',
            'duration_ms' => $this->elapsed($event->invocationId),
            'steps' => $steps->count(),
            'usage' => $response->usage,
            'step_usages' => $steps->map(fn (Step $step): Usage => $step->usage)->values()->all(),
        ], [
            'instructions' => $this->instructions($prompt->agent),
            'input_text' => $this->inputText($prompt->prompt, $prompt->attachments->all()),
            'history' => $this->history($prompt->agent),
            'output_text' => $response->text,
            'tool_calls' => $steps->map(fn (Step $step) => $this->describeStep($step))->values()->all() ?: null,
        ]);
    }

    public function handleAgentFailed(AgentFailed $event): void
    {
        $prompt = $event->prompt;

        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'parent_invocation_id' => $prompt->parentInvocationId,
            'operation' => AiUsageOperation::Text,
            'provider' => $prompt->provider->name(),
            'model' => $prompt->model,
            'requested_model' => $prompt->model,
            'agent' => $this->agentName($prompt->agent),
            'status' => 'error',
            'error' => $event->exception,
            'duration_ms' => $this->elapsed($event->invocationId),
            'steps' => 0,
        ], [
            'instructions' => $this->instructions($prompt->agent),
            'input_text' => $this->inputText($prompt->prompt, $prompt->attachments->all()),
            'history' => $this->history($prompt->agent),
        ]);
    }

    public function handleEmbeddingsGenerated(EmbeddingsGenerated $event): void
    {
        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'operation' => AiUsageOperation::Embeddings,
            'provider' => $event->provider->name(),
            'model' => $event->response->meta->model ?? $event->model,
            'requested_model' => $event->model,
            'agent' => 'Embeddings',
            'usage' => new Usage($event->response->tokens),
            'steps' => 1,
        ], [
            'input_text' => implode("\n---\n", array_map('strval', $event->prompt->inputs)),
        ]);
    }

    public function handleTranscriptionGenerated(TranscriptionGenerated $event): void
    {
        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'operation' => AiUsageOperation::Transcription,
            'provider' => $event->provider->name(),
            'model' => $event->response->meta->model ?? $event->model,
            'requested_model' => $event->model,
            'agent' => 'Transcription',
            'usage' => $event->response->usage,
            'steps' => 1,
        ], [
            'input_text' => '[áudio]',
            'output_text' => $event->response->text,
        ]);
    }

    public function handleAudioGenerated(AudioGenerated $event): void
    {
        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'operation' => AiUsageOperation::TextToSpeech,
            'provider' => $event->provider->name(),
            'model' => $event->response->meta->model ?? $event->model,
            'requested_model' => $event->model,
            'agent' => 'TextToSpeech',
            'units' => mb_strlen($event->prompt->text),
            'unit_type' => 'characters',
            'steps' => 1,
        ], [
            'instructions' => $event->prompt->instructions,
            'input_text' => $event->prompt->text,
        ]);
    }

    public function handleImageGenerated(ImageGenerated $event): void
    {
        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'operation' => AiUsageOperation::Image,
            'provider' => $event->provider->name(),
            'model' => $event->model,
            'requested_model' => $event->model,
            'agent' => 'Image',
            'units' => max(1, count($event->response->images ?? [])),
            'unit_type' => 'images',
            'steps' => 1,
        ], [
            'input_text' => $event->prompt->prompt,
        ]);
    }

    public function handleReranked(Reranked $event): void
    {
        $this->recorder->record([
            'invocation_id' => $event->invocationId,
            'operation' => AiUsageOperation::Rerank,
            'provider' => $event->provider->name(),
            'model' => $event->model,
            'requested_model' => $event->model,
            'agent' => 'Reranking',
            'units' => count($event->prompt->documents),
            'unit_type' => 'documents',
            'steps' => 1,
        ], [
            'input_text' => $event->prompt->query,
        ]);
    }

    /**
     * Agentes anônimos (ex.: resumo de conversa) não têm nome de classe útil: a origem informa o rótulo.
     */
    private function agentName(Agent $agent): string
    {
        $label = AiUsageContext::current()['agent_label'] ?? null;

        if ((new ReflectionClass($agent))->isAnonymous()) {
            return (string) ($label ?? 'AnonymousAgent');
        }

        return class_basename($agent);
    }

    private function elapsed(string $invocationId): int
    {
        $startedAt = self::$startedAt[$invocationId] ?? null;
        unset(self::$startedAt[$invocationId]);

        return $startedAt === null ? 0 : (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function instructions(Agent $agent): ?string
    {
        try {
            $instructions = $agent->instructions();

            return $instructions instanceof Stringable || is_string($instructions) ? (string) $instructions : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{role: string, content: string|null}>|null
     */
    private function history(Agent $agent): ?array
    {
        if (! $agent instanceof Conversational) {
            return null;
        }

        try {
            $messages = [];

            foreach ($agent->messages() as $message) {
                $message = Message::tryFrom($message);
                $messages[] = ['role' => $message->role->value, 'content' => $message->content];
            }

            return $messages ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, mixed>  $attachments
     */
    private function inputText(string $prompt, array $attachments): string
    {
        if ($attachments === []) {
            return $prompt;
        }

        $names = array_map(fn ($file) => is_object($file) && method_exists($file, 'name') ? (string) $file->name() : class_basename($file), $attachments);

        return $prompt."\n[anexos: ".implode(', ', $names).']';
    }

    /**
     * @return array<string, mixed>
     */
    private function describeStep(Step $step): array
    {
        return [
            'text' => $step->text,
            'finish_reason' => $step->finishReason->value,
            'usage' => $step->usage->toArray(),
            'tool_calls' => array_map(fn (ToolCall $call) => ['name' => $call->name, 'arguments' => $call->arguments], $step->toolCalls),
            'tool_results' => array_map(fn (ToolResult $result) => [
                'name' => $result->name,
                'result' => Str::limit(is_string($result->result) ? $result->result : (string) json_encode($result->result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), self::TOOL_RESULT_LIMIT),
            ], $step->toolResults),
        ];
    }
}
