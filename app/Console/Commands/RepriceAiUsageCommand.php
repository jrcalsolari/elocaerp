<?php

namespace App\Console\Commands;

use App\Ai\Usage\AiCostCalculator;
use App\Ai\Usage\ExchangeRateService;
use App\Models\AiUsageEvent;
use Illuminate\Console\Command;
use Laravel\Ai\Responses\Data\Usage;

class RepriceAiUsageCommand extends Command
{
    protected $signature = 'ai-usage:reprice
        {--model= : Só este modelo}
        {--from= : Data inicial (Y-m-d)}
        {--to= : Data final (Y-m-d)}
        {--all : Recalcula também chamadas que já têm custo (por padrão só as sem custo)}';

    protected $description = 'Recalcula o custo de chamadas de IA (ex.: depois de cadastrar o preço de um modelo novo)';

    public function handle(AiCostCalculator $calculator, ExchangeRateService $rates): int
    {
        $query = AiUsageEvent::query()
            ->with('payload:id,usage_event_id,tool_calls')
            ->when(! $this->option('all'), fn ($query) => $query->where(fn ($pending) => $pending->where('pricing_missing', true)->orWhereNull('cost_usd')))
            ->when($this->option('model'), fn ($query, $model) => $query->where('model', $model))
            ->when($this->option('from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($this->option('to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to));

        $updated = 0;
        $stillMissing = 0;

        $query->chunkById(500, function ($events) use ($calculator, $rates, &$updated, &$stillMissing): void {
            foreach ($events as $event) {
                $cost = $event->billable_units !== null
                    ? $calculator->forUnits($event->provider, $event->model, $event->operation, (string) $event->billable_units, $event->created_at)
                    : $calculator->forTokens($event->provider, $event->model, $event->operation, $this->stepUsages($event), $event->created_at);

                if ($cost->pricingMissing) {
                    $stillMissing++;

                    continue;
                }

                $rate = $event->usd_brl_rate !== null ? (string) $event->usd_brl_rate : $rates->usdBrlFor($event->created_at)['rate'];

                $event->update([
                    'cost_usd' => $cost->costUsd,
                    'usd_brl_rate' => $rate,
                    'cost_brl' => $calculator->toBrl((string) $cost->costUsd, $rate),
                    'pricing_id' => $cost->pricingId,
                    'pricing_missing' => false,
                ]);
                $updated++;
            }
        });

        $this->info("{$updated} chamada(s) recalculada(s); {$stillMissing} ainda sem preço cadastrado.");

        return self::SUCCESS;
    }

    /**
     * Usa o uso por passo guardado nos textos (faixa de contexto longo exata); sem ele, o total da chamada.
     *
     * @return list<Usage>
     */
    private function stepUsages(AiUsageEvent $event): array
    {
        $steps = collect($event->payload?->tool_calls ?? [])
            ->pluck('usage')
            ->filter(fn ($usage) => is_array($usage))
            ->map(fn (array $usage) => new Usage(
                (int) ($usage['prompt_tokens'] ?? 0),
                (int) ($usage['completion_tokens'] ?? 0),
                (int) ($usage['cache_write_input_tokens'] ?? 0),
                (int) ($usage['cache_read_input_tokens'] ?? 0),
                (int) ($usage['reasoning_tokens'] ?? 0),
            ))
            ->values()
            ->all();

        return $steps !== [] ? $steps : [new Usage(
            $event->input_tokens,
            $event->output_tokens,
            $event->cache_write_input_tokens,
            $event->cached_input_tokens,
            $event->reasoning_tokens,
        )];
    }
}
