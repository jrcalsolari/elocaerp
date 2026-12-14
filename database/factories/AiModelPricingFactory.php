<?php

namespace Database\Factories;

use App\Enums\AiUsageOperation;
use App\Models\AiModelPricing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModelPricing>
 */
class AiModelPricingFactory extends Factory
{
    protected $model = AiModelPricing::class;

    public function definition(): array
    {
        return [
            'provider' => 'openai',
            'model' => 'gpt-5.4-mini',
            'operation' => AiUsageOperation::Text,
            'min_context_tokens' => 0,
            'input_per_mtok_usd' => '0.750000',
            'cached_input_per_mtok_usd' => '0.075000',
            'cache_write_per_mtok_usd' => null,
            'output_per_mtok_usd' => '4.500000',
            'effective_from' => '2020-01-01',
        ];
    }
}
