<?php

namespace App\Console\Commands;

use App\Models\AiUsagePayload;
use Illuminate\Console\Command;

class PurgeAiUsagePayloadsCommand extends Command
{
    protected $signature = 'ai-usage:purge-payloads';

    protected $description = 'Apaga os textos de entrada/saída de IA mais antigos que a retenção (tokens e custos ficam)';

    public function handle(): int
    {
        $days = max(1, (int) config('ai_usage.payload_retention_days', 180));

        $purged = AiUsagePayload::query()
            ->whereNull('purged_at')
            ->where('created_at', '<', now()->subDays($days))
            ->update([
                'instructions' => null,
                'input_text' => null,
                'history' => null,
                'output_text' => null,
                'tool_calls' => null,
                'purged_at' => now(),
            ]);

        $this->info("Textos de {$purged} chamada(s) de IA apagados (retenção de {$days} dias).");

        return self::SUCCESS;
    }
}
