<?php

namespace App\Services\Construtor;

use App\Models\ConstrutorUsageEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UsageRecorder
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $tenantId,
        string $userId,
        ?string $pageId,
        string $provider,
        string $model,
        int $inputTokens,
        int $outputTokens,
        string $status,
        int $durationMs,
        array $metadata = [],
    ): void {
        if (! Schema::connection('central')->hasTable('construtor_usage_events')) {
            return;
        }

        ConstrutorUsageEvent::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'page_id' => $pageId,
            'provider' => $provider,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'estimated_cost' => $this->estimateCost($model, $inputTokens, $outputTokens),
            'status' => $status,
            'duration_ms' => $durationMs,
            'metadata' => $metadata,
        ]);
    }

    public function withinLimits(string $tenantId): bool
    {
        if (! Schema::connection('central')->hasTable('construtor_usage_events')) {
            return true;
        }

        $monthTokens = ConstrutorUsageEvent::query()
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum(DB::raw('input_tokens + output_tokens'));

        return $monthTokens < config('construtor.limits.max_tokens_per_month', 500000);
    }

    private function estimateCost(string $model, int $inputTokens, int $outputTokens): float
    {
        // Placeholder simples para billing futuro
        $inputRate = 0.0000015;
        $outputRate = 0.000006;

        return round(($inputTokens * $inputRate) + ($outputTokens * $outputRate), 6);
    }
}
