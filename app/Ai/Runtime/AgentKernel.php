<?php

namespace App\Ai\Runtime;

use App\Ai\Usage\AiUsageContext;
use App\Services\Ai\Usage\AiUsageReportService;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use RuntimeException;
use Throwable;

/**
 * Ponto único por onde os agentes do ERP chamam o modelo: escolhe provider/modelo pelo papel do agente,
 * aplica o timeout e marca a origem do turno para o log de uso (RecordAiUsage grava tokens e custo).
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
        $timeout ??= (int) config('ai_assistant.timeout', 120);

        /** Saída estruturada é JSON para o sistema, não texto para a tela: nunca transmite em trechos. */
        if ($agent instanceof HasStructuredOutput) {
            $stream = null;
        }

        /** O consumo é gravado pelo RecordAiUsage (eventos do SDK); aqui só se informa a origem do turno. */
        return AiUsageContext::scope([
            'role' => $role,
            'conversation_id' => $meta['conversation_id'] ?? null,
            'user_id' => $meta['user_id'] ?? null,
            'requested_model' => $model,
        ], fn () => $stream !== null
            ? $this->streamed($agent, $message, $provider, $model, $timeout, $stream)
            : $agent->prompt($message, provider: $provider, model: $model, timeout: $timeout));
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
     * Teto mensal de tokens por empresa (0 = sem limite).
     */
    public function withinMonthlyLimit(): bool
    {
        $limit = (int) config('ai_assistant.limits.max_tokens_per_month', 0);

        if ($limit <= 0 || ! tenancy()->initialized) {
            return true;
        }

        try {
            $used = app(AiUsageReportService::class)->tenantMonthTotals((string) tenant('id'))['total_tokens'];
        } catch (Throwable $exception) {
            report($exception);

            return true;
        }

        return $used < $limit;
    }
}
