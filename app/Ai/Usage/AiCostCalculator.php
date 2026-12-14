<?php

namespace App\Ai\Usage;

use App\Enums\AiUsageOperation;
use App\Models\AiModelPricing;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Laravel\Ai\Responses\Data\Usage;

/**
 * Calcula o custo exato em USD pela tabela ai_model_pricings vigente na data da chamada.
 *
 * O SDK normaliza o Usage em todos os drivers: promptTokens já vem SEM os tokens de cache (lidos e gravados,
 * que chegam separados) e completionTokens já inclui o raciocínio. Por isso a fórmula é a mesma para todos:
 * entrada × tarifa + cache lido × tarifa de cache + cache gravado × tarifa de escrita + saída × tarifa de saída.
 * Texto é calculado passo a passo, porque a faixa de contexto longo vale por requisição ao provedor.
 */
class AiCostCalculator
{
    private const SCALE = 8;

    /** @var array<string, Collection<int, AiModelPricing>> */
    private array $pricingCache = [];

    /**
     * @param  list<Usage>  $stepUsages  uso de cada requisição ao provedor (passos do turno)
     */
    public function forTokens(string $provider, string $model, AiUsageOperation $operation, array $stepUsages, CarbonInterface $at): AiCostResult
    {
        $total = BigDecimal::zero();
        $pricingId = null;

        foreach ($stepUsages as $usage) {
            $contextTokens = $usage->promptTokens + $usage->cacheReadInputTokens + $usage->cacheWriteInputTokens;
            $pricing = $this->resolve($provider, $model, $operation, $at, $contextTokens);

            if ($pricing === null) {
                return AiCostResult::missing();
            }

            $pricingId ??= $pricing->id;
            $input = BigDecimal::of((string) $pricing->input_per_mtok_usd);
            $cached = $pricing->cached_input_per_mtok_usd !== null ? BigDecimal::of((string) $pricing->cached_input_per_mtok_usd) : $input;
            $cacheWrite = $pricing->cache_write_per_mtok_usd !== null ? BigDecimal::of((string) $pricing->cache_write_per_mtok_usd) : $input;
            $output = BigDecimal::of((string) $pricing->output_per_mtok_usd);

            $total = $total
                ->plus($input->multipliedBy($usage->promptTokens))
                ->plus($cached->multipliedBy($usage->cacheReadInputTokens))
                ->plus($cacheWrite->multipliedBy($usage->cacheWriteInputTokens))
                ->plus($output->multipliedBy($usage->completionTokens));
        }

        if ($stepUsages === []) {
            $pricing = $this->resolve($provider, $model, $operation, $at, 0);

            if ($pricing === null) {
                return AiCostResult::missing();
            }

            $pricingId = $pricing->id;
        }

        return new AiCostResult(
            (string) $total->dividedBy(1_000_000, self::SCALE, RoundingMode::HalfUp),
            $pricingId,
            false,
        );
    }

    /**
     * Cobrança por unidade (caracteres de voz, segundos de áudio, imagens).
     */
    public function forUnits(string $provider, string $model, AiUsageOperation $operation, string|int|float $units, CarbonInterface $at): AiCostResult
    {
        $pricing = $this->resolve($provider, $model, $operation, $at, 0);

        if ($pricing === null || $pricing->per_unit_usd === null) {
            return AiCostResult::missing();
        }

        $cost = BigDecimal::of((string) $pricing->per_unit_usd)
            ->multipliedBy(BigDecimal::of((string) $units))
            ->toScale(self::SCALE, RoundingMode::HalfUp);

        return new AiCostResult((string) $cost, $pricing->id, false);
    }

    /**
     * Converte USD para BRL com a cotação informada (6 casas).
     */
    public function toBrl(string $costUsd, string $rate): string
    {
        return (string) BigDecimal::of($costUsd)
            ->multipliedBy(BigDecimal::of($rate))
            ->toScale(6, RoundingMode::HalfUp);
    }

    /**
     * Preço mais específico para o modelo (exato > prefixo mais longo) na maior faixa de contexto alcançada.
     */
    public function resolve(string $provider, string $model, AiUsageOperation $operation, CarbonInterface $at, int $contextTokens): ?AiModelPricing
    {
        $candidates = $this->pricingsFor($provider, $operation, $at)
            ->filter(fn (AiModelPricing $pricing) => $pricing->matchesModel($model));

        if ($candidates->isEmpty()) {
            return null;
        }

        $specificity = fn (AiModelPricing $pricing): int => str_ends_with($pricing->model, '*')
            ? strlen($pricing->model) - 1
            : PHP_INT_MAX;

        $best = $candidates->max($specificity);

        return $candidates
            ->filter(fn (AiModelPricing $pricing) => $specificity($pricing) === $best)
            ->filter(fn (AiModelPricing $pricing) => $pricing->min_context_tokens <= $contextTokens)
            ->sortByDesc('min_context_tokens')
            ->first();
    }

    /**
     * @return Collection<int, AiModelPricing>
     */
    private function pricingsFor(string $provider, AiUsageOperation $operation, CarbonInterface $at): Collection
    {
        $date = $at->toDateString();
        $key = "{$provider}|{$operation->value}|{$date}";

        return $this->pricingCache[$key] ??= AiModelPricing::query()
            ->where('provider', $provider)
            ->where('operation', $operation->value)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->get();
    }
}
