<?php

namespace App\Ai\Runtime;

use App\Models\AiUsageEvent;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use RuntimeException;
use Throwable;

/**
 * Ponto único por onde os agentes do ERP chamam o modelo: escolhe provider/modelo pelo papel do agente,
 * aplica o timeout e registra o consumo de tokens de cada turno em ai_usage_events.
 */
class AgentKernel
{
    public const ROLE_ORCHESTRATOR = 'orchestrator';

    public const ROLE_SCREEN = 'screen';

    public const ROLE_AUTOMATION = 'automation';

    public const ROLE_UTILITY = 'utility';

    /**
     * @return array{provider: string, model: string}
     */
    public function modelFor(string $role): array
    {
        $provider = $role === self::ROLE_ORCHESTRATOR
            ? (config('ai_assistant.cockpit.provider') ?: config('ai_assistant.provider'))
            : config('ai_assistant.provider');

        $model = match ($role) {
            self::ROLE_ORCHESTRATOR => config('ai_assistant.cockpit.model') ?: config('ai_assistant.models.orchestrator'),
            default => config("ai_assistant.models.{$role}"),
        };

        return [
            'provider' => (string) $provider,
            'model' => (string) ($model ?: config('ai_assistant.model')),
        ];
    }

    /**
     * @param  array{conversation_id?: string|null, user_id?: string|null}  $meta
     */
    public function prompt(Agent $agent, string $message, string $role, array $meta = [], ?int $timeout = null, ?AiTextStreamBroadcaster $stream = null): AgentResponse
    {
        ['provider' => $provider, 'model' => $model] = $this->modelFor($role);
        $startedAt = hrtime(true);
        $timeout ??= (int) config('ai_assistant.timeout', 120);

        /** Saída estruturada é JSON para o sistema, não texto para a tela: nunca transmite em trechos. */
        if ($agent instanceof HasStructuredOutput) {
            $stream = null;
        }

        try {
            $response = $stream !== null
                ? $this->streamed($agent, $message, $provider, $model, $timeout, $stream)
                : $agent->prompt($message, provider: $provider, model: $model, timeout: $timeout);
        } catch (Throwable $exception) {
            $this->record($agent, $role, $provider, $model, null, 0, 'error', $this->elapsedMs($startedAt), $meta);

            throw $exception;
        }

        $this->record(
            $agent,
            $role,
            $provider,
            $model,
            $response->usage,
            count($response->steps),
            $response->hasPendingApprovals() ? 'pending_approval' : 'ok',
            $this->elapsedMs($startedAt),
            $meta,
        );

        return $response;
    }

    /**
     * Mesmo turno, em streaming: o texto vai para a tela enquanto é escrito e a resposta final é a mesma do prompt().
     */
    private function streamed(Agent $agent, string $message, string $provider, string $model, int $timeout, AiTextStreamBroadcaster $stream): AgentResponse
    {
        $final = null;
        $response = $agent->stream($message, provider: $provider, model: $model, timeout: $timeout)
            ->then(function (StreamedAgentResponse $completed) use (&$final) {
                $final = $completed;
            });

        foreach ($response as $event) {
            if ($event instanceof TextDelta) {
                $stream->push($event->delta);
            } elseif ($event instanceof ToolCall) {
                $stream->restart();
            }
        }

        $stream->flush();

        return $final ?? throw new RuntimeException('O modelo encerrou a resposta sem concluir o turno.');
    }

    /**
     * @param  array{conversation_id?: string|null, user_id?: string|null}  $meta
     */
    public function record(
        Agent|string $agent,
        string $role,
        string $provider,
        string $model,
        ?Usage $usage,
        int $steps,
        string $status,
        int $durationMs,
        array $meta = [],
    ): void {
        try {
            AiUsageEvent::query()->create([
                'tenant_id' => tenancy()->initialized ? (string) tenant('id') : null,
                'user_id' => $meta['user_id'] ?? auth()->id(),
                'conversation_id' => $meta['conversation_id'] ?? null,
                'role' => $role,
                'agent' => is_string($agent) ? $agent : class_basename($agent),
                'provider' => $provider,
                'model' => $model,
                'input_tokens' => $usage?->promptTokens ?? 0,
                'cached_input_tokens' => $usage?->cacheReadInputTokens ?? 0,
                'output_tokens' => $usage?->completionTokens ?? 0,
                'steps' => $steps,
                'status' => $status,
                'duration_ms' => $durationMs,
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Teto mensal de tokens por empresa (0 = sem limite).
     */
    public function withinMonthlyLimit(): bool
    {
        $limit = (int) config('ai_assistant.limits.max_tokens_per_month', 0);

        if ($limit <= 0 || ! tenancy()->initialized) {
            return true;
        }

        try {
            $used = (int) AiUsageEvent::query()
                ->where('tenant_id', (string) tenant('id'))
                ->where('created_at', '>=', now()->startOfMonth())
                ->sum(DB::raw('input_tokens + output_tokens'));
        } catch (Throwable $exception) {
            report($exception);

            return true;
        }

        return $used < $limit;
    }

    private function elapsedMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
