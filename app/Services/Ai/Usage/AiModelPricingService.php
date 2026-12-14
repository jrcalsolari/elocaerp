<?php

namespace App\Services\Ai\Usage;

use App\Models\AiModelPricing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Versiona a tabela de preços: um preço novo encerra a vigência do anterior do mesmo modelo/faixa,
 * sem alterar o custo já gravado nas chamadas passadas.
 */
class AiModelPricingService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createVersion(array $data): AiModelPricing
    {
        return DB::connection('central')->transaction(function () use ($data): AiModelPricing {
            $from = CarbonImmutable::parse($data['effective_from'])->startOfDay();
            $data['min_context_tokens'] = (int) ($data['min_context_tokens'] ?? 0);

            AiModelPricing::query()
                ->where('provider', $data['provider'])
                ->where('model', $data['model'])
                ->where('operation', $data['operation'])
                ->where('min_context_tokens', $data['min_context_tokens'])
                ->whereNull('effective_to')
                ->whereDate('effective_from', '<', $from->toDateString())
                ->update(['effective_to' => $from->subDay()->toDateString()]);

            return AiModelPricing::query()->create($data);
        });
    }
}
