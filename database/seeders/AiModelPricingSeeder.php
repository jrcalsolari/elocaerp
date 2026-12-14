<?php

namespace Database\Seeders;

use App\Enums\AiUsageOperation;
use App\Models\AiModelPricing;
use Illuminate\Database\Seeder;

/**
 * Preços oficiais (USD por 1M tokens, tier Standard) dos modelos usados pela plataforma.
 * Conferidos em 2026-12-12 nas páginas oficiais de cada provedor. Mudou o preço? Crie nova linha com nova vigência.
 */
class AiModelPricingSeeder extends Seeder
{
    private const OPENAI_URL = 'https://developers.openai.com/api/docs/pricing';

    private const ELEVEN_URL = 'https://elevenlabs.io/pricing/api';

    private const EFFECTIVE_FROM = '2026-01-01';

    public function run(): void
    {
        foreach ($this->prices() as $price) {
            AiModelPricing::query()->updateOrCreate(
                [
                    'provider' => $price['provider'],
                    'model' => $price['model'],
                    'operation' => $price['operation'] ?? AiUsageOperation::Text->value,
                    'min_context_tokens' => $price['min_context_tokens'] ?? 0,
                    'effective_from' => self::EFFECTIVE_FROM,
                ],
                [
                    'input_per_mtok_usd' => $price['input'] ?? 0,
                    'cached_input_per_mtok_usd' => $price['cached'] ?? null,
                    'cache_write_per_mtok_usd' => $price['cache_write'] ?? null,
                    'output_per_mtok_usd' => $price['output'] ?? 0,
                    'per_unit_usd' => $price['per_unit'] ?? null,
                    'unit_type' => $price['unit_type'] ?? null,
                    'source_url' => $price['url'] ?? self::OPENAI_URL,
                ],
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function prices(): array
    {
        $longContext = 272_001;

        return [
            ['provider' => 'openai', 'model' => 'gpt-5.5*', 'input' => '5.00', 'cached' => '0.50', 'output' => '30.00'],
            ['provider' => 'openai', 'model' => 'gpt-5.5*', 'min_context_tokens' => $longContext, 'input' => '10.00', 'cached' => '1.00', 'output' => '45.00'],
            ['provider' => 'openai', 'model' => 'gpt-5.4-mini*', 'input' => '0.75', 'cached' => '0.075', 'output' => '4.50'],
            ['provider' => 'openai', 'model' => 'gpt-5.4-nano*', 'input' => '0.20', 'cached' => '0.02', 'output' => '1.25'],
            ['provider' => 'openai', 'model' => 'gpt-5.4*', 'input' => '2.50', 'cached' => '0.25', 'output' => '15.00'],
            ['provider' => 'openai', 'model' => 'gpt-5.4*', 'min_context_tokens' => $longContext, 'input' => '5.00', 'cached' => '0.50', 'output' => '22.50'],
            ['provider' => 'openai', 'model' => 'gpt-4.1-mini*', 'input' => '0.40', 'cached' => '0.10', 'output' => '1.60'],
            ['provider' => 'openai', 'model' => 'gpt-4.1*', 'input' => '2.00', 'cached' => '0.50', 'output' => '8.00'],
            ['provider' => 'openai', 'model' => 'gpt-4o-mini-transcribe*', 'operation' => AiUsageOperation::Transcription->value, 'input' => '1.25', 'output' => '5.00'],
            ['provider' => 'openai', 'model' => 'gpt-4o-transcribe*', 'operation' => AiUsageOperation::Transcription->value, 'input' => '2.50', 'output' => '10.00'],
            ['provider' => 'openai', 'model' => 'gpt-4o-mini*', 'input' => '0.15', 'cached' => '0.075', 'output' => '0.60'],
            ['provider' => 'openai', 'model' => 'gpt-4o*', 'input' => '2.50', 'cached' => '1.25', 'output' => '10.00'],
            ['provider' => 'openai', 'model' => 'text-embedding-3-small', 'operation' => AiUsageOperation::Embeddings->value, 'input' => '0.02'],
            ['provider' => 'openai', 'model' => 'text-embedding-3-large', 'operation' => AiUsageOperation::Embeddings->value, 'input' => '0.13'],
            ['provider' => 'eleven', 'model' => 'eleven_flash*', 'operation' => AiUsageOperation::TextToSpeech->value, 'per_unit' => '0.00005', 'unit_type' => 'characters', 'url' => self::ELEVEN_URL],
            ['provider' => 'eleven', 'model' => 'eleven_turbo*', 'operation' => AiUsageOperation::TextToSpeech->value, 'per_unit' => '0.00005', 'unit_type' => 'characters', 'url' => self::ELEVEN_URL],
        ];
    }
}
