<?php

namespace App\Ai\Usage;

use App\Enums\AiUsageOperation;
use App\Models\AiUsageEvent;
use App\Models\AiUsagePayload;
use App\Services\Cockpit\CockpitBroadcastService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\Usage;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Grava cada chamada de IA da plataforma: origem, modelo, tokens, custo em USD/BRL e os textos.
 * Nunca interrompe a chamada de IA: qualquer falha aqui é só reportada.
 */
class AiUsageRecorder
{
    public function __construct(
        private readonly AiCostCalculator $calculator,
        private readonly ExchangeRateService $exchangeRates,
        private readonly PayloadSanitizer $sanitizer,
    ) {}

    /**
     * @param  array{
     *     invocation_id?: string|null,
     *     parent_invocation_id?: string|null,
     *     operation: AiUsageOperation,
     *     provider: string,
     *     model: string,
     *     requested_model?: string|null,
     *     agent?: string|null,
     *     status?: string,
     *     error?: Throwable|null,
     *     duration_ms?: int,
     *     steps?: int,
     *     usage?: Usage|null,
     *     step_usages?: list<Usage>,
     *     units?: int|float|string|null,
     *     unit_type?: string|null,
     *     metadata?: array<string, mixed>|null,
     * }  $call
     * @param  array{instructions?: string|null, input_text?: string|null, history?: array<int, mixed>|null, output_text?: string|null, tool_calls?: array<int, mixed>|null}|null  $payload
     */
    public function record(array $call, ?array $payload = null): ?AiUsageEvent
    {
        try {
            $event = $this->persist($call, $payload);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        $this->notifyCockpit($event);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $call
     * @param  array<string, mixed>|null  $payload
     */
    private function persist(array $call, ?array $payload): AiUsageEvent
    {
        $now = now();
        $origin = AiUsageContext::current();
        $operation = $call['operation'];
        $usage = $call['usage'] ?? null;
        $stepUsages = $call['step_usages'] ?? [];

        if ($stepUsages === [] && $usage !== null) {
            $stepUsages = [$usage];
        }

        $usage ??= array_reduce($stepUsages, fn (Usage $carry, Usage $step) => $carry->add($step), new Usage);
        $units = $call['units'] ?? null;
        $failed = ($call['status'] ?? 'ok') === 'error';

        $cost = match (true) {
            $failed && $usage->promptTokens === 0 && $usage->completionTokens === 0 => new AiCostResult('0.00000000', null, false),
            $units !== null => $this->calculator->forUnits($call['provider'], $call['model'], $operation, $units, $now),
            default => $this->calculator->forTokens($call['provider'], $call['model'], $operation, $stepUsages, $now),
        };

        $rate = $this->exchangeRates->usdBrlFor($now);
        $error = $call['error'] ?? null;

        $event = AiUsageEvent::query()->create([
            'invocation_id' => $call['invocation_id'] ?? (string) Str::uuid7(),
            'parent_invocation_id' => $call['parent_invocation_id'] ?? null,
            'tenant_id' => tenancy()->initialized ? (string) tenant('id') : null,
            'user_id' => $origin['user_id'] ?? auth()->id(),
            'conversation_id' => $origin['conversation_id'] ?? null,
            'source' => $origin['source'] ?? null,
            'operation' => $operation,
            'route_name' => $origin['route_name'] ?? (app()->runningInConsole() ? null : request()->route()?->getName()),
            'screen_key' => $origin['screen_key'] ?? null,
            'context' => array_diff_key($origin, array_flip(AiUsageContext::COLUMN_KEYS)) ?: null,
            'role' => $origin['role'] ?? $operation->value,
            'agent' => Str::limit((string) ($call['agent'] ?? $operation->value), 125, ''),
            'provider' => $call['provider'],
            'model' => $call['model'],
            'requested_model' => $call['requested_model'] ?? $origin['requested_model'] ?? null,
            'input_tokens' => $usage->promptTokens,
            'cached_input_tokens' => $usage->cacheReadInputTokens,
            'cache_write_input_tokens' => $usage->cacheWriteInputTokens,
            'output_tokens' => $usage->completionTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
            'total_tokens' => $usage->promptTokens + $usage->cacheReadInputTokens + $usage->cacheWriteInputTokens + $usage->completionTokens,
            'billable_units' => $units !== null ? (string) $units : null,
            'unit_type' => $call['unit_type'] ?? null,
            'cost_usd' => $cost->costUsd,
            'usd_brl_rate' => $rate['rate'],
            'cost_brl' => $cost->costUsd !== null ? $this->calculator->toBrl($cost->costUsd, $rate['rate']) : null,
            'pricing_missing' => $cost->pricingMissing,
            'rate_fallback' => $rate['fallback'],
            'pricing_id' => $cost->pricingId,
            'steps' => $call['steps'] ?? count($stepUsages),
            'status' => $call['status'] ?? 'ok',
            'error_class' => $error ? $error::class : null,
            'error_message' => $error ? Str::limit($error->getMessage(), 2000) : null,
            'duration_ms' => $call['duration_ms'] ?? 0,
            'metadata' => $call['metadata'] ?? null,
        ]);

        if ($payload !== null) {
            AiUsagePayload::query()->create([
                'usage_event_id' => $event->id,
                'instructions' => $this->sanitizer->text($payload['instructions'] ?? null),
                'input_text' => $this->sanitizer->text($payload['input_text'] ?? null),
                'history' => $this->sanitizer->structured($payload['history'] ?? null),
                'output_text' => $this->sanitizer->text($payload['output_text'] ?? null),
                'tool_calls' => $this->sanitizer->structured($payload['tool_calls'] ?? null),
            ]);
        }

        return $event;
    }

    /**
     * Atualiza a aba de IA do Cockpit da empresa depois da resposta, no máximo uma vez a cada N segundos.
     */
    private function notifyCockpit(AiUsageEvent $event): void
    {
        if ($event->tenant_id === null || config('broadcasting.default') !== 'pusher') {
            return;
        }

        $throttle = max(1, (int) config('ai_usage.broadcast_throttle_seconds', 10));

        if (! Cache::add("ai-usage-broadcast:{$event->tenant_id}", true, $throttle)) {
            return;
        }

        defer(function (): void {
            try {
                app(CockpitBroadcastService::class)->dispatchTab('ia');
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
