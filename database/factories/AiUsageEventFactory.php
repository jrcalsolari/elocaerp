<?php

namespace Database\Factories;

use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use App\Models\AiUsageEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiUsageEvent>
 */
class AiUsageEventFactory extends Factory
{
    protected $model = AiUsageEvent::class;

    public function definition(): array
    {
        $input = fake()->numberBetween(100, 5000);
        $output = fake()->numberBetween(10, 800);

        return [
            'invocation_id' => (string) Str::uuid7(),
            'tenant_id' => 'demo',
            'source' => AiUsageSource::ScreenCopilot,
            'operation' => AiUsageOperation::Text,
            'role' => 'screen',
            'agent' => 'ScreenCopilotAgent',
            'provider' => 'openai',
            'model' => 'gpt-5.4-mini',
            'requested_model' => 'gpt-5.4-mini',
            'input_tokens' => $input,
            'cached_input_tokens' => 0,
            'cache_write_input_tokens' => 0,
            'output_tokens' => $output,
            'reasoning_tokens' => 0,
            'total_tokens' => $input + $output,
            'cost_usd' => '0.00100000',
            'usd_brl_rate' => '5.000000',
            'cost_brl' => '0.005000',
            'steps' => 1,
            'status' => 'ok',
            'duration_ms' => fake()->numberBetween(200, 4000),
        ];
    }

    public function forTenant(string $tenantId): static
    {
        return $this->state(fn () => ['tenant_id' => $tenantId]);
    }
}
