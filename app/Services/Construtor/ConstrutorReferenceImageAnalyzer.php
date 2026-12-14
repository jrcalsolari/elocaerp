<?php

namespace App\Services\Construtor;

use App\Ai\Usage\AiUsageContext;
use App\Ai\Usage\AiUsageRecorder;
use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\Usage;

class ConstrutorReferenceImageAnalyzer
{
    public function analyze(UploadedFile $image): ?string
    {
        $key = (string) config('ai.providers.openai.key');

        if ($key === '') {
            return null;
        }

        $bytes = @file_get_contents($image->getRealPath() ?: '');

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $mime = $image->getMimeType() ?: 'image/png';
        $base64 = base64_encode($bytes);

        $model = (string) config('construtor.model', 'gpt-4o-mini');
        $startedAt = hrtime(true);

        $response = Http::withToken($key)
            ->timeout(20)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Analise esta imagem de referência de UI e retorne somente um resumo curto em pt-BR com: estrutura visual, paleta aproximada, densidade de informação e componentes percebidos.',
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => "data:{$mime};base64,{$base64}",
                            ],
                        ],
                    ],
                ]],
                'max_tokens' => 180,
                'temperature' => 0.2,
            ]);

        $this->recordUsage($response, $model, $startedAt);

        if (! $response->ok()) {
            return null;
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (is_string($content) && trim($content) !== '') {
            return trim($content);
        }

        if (is_array($content)) {
            $text = collect($content)
                ->map(fn ($part) => is_array($part) ? ($part['text'] ?? null) : null)
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->implode("\n");

            return trim($text) !== '' ? trim($text) : null;
        }

        return null;
    }

    /**
     * Chamada HTTP direta (fora do SDK): grava o consumo no log de uso de IA com o mesmo critério do SDK
     * (entrada sem cache separada dos tokens lidos do cache).
     */
    private function recordUsage(Response $response, string $model, int|float $startedAt): void
    {
        $usage = (array) $response->json('usage', []);
        $cached = (int) data_get($usage, 'prompt_tokens_details.cached_tokens', 0);
        $text = data_get($response->json(), 'choices.0.message.content');

        AiUsageContext::scope(['source' => AiUsageContext::source() ?? AiUsageSource::ConstrutorStudio, 'agent_label' => 'ReferenceImageAnalyzer'], fn () => app(AiUsageRecorder::class)->record([
            'operation' => AiUsageOperation::Text,
            'provider' => 'openai',
            'model' => (string) ($response->json('model') ?: $model),
            'requested_model' => $model,
            'agent' => 'ConstrutorReferenceImageAnalyzer',
            'status' => $response->ok() ? 'ok' : 'error',
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'usage' => new Usage(
                max(0, (int) ($usage['prompt_tokens'] ?? 0) - $cached),
                (int) ($usage['completion_tokens'] ?? 0),
                0,
                $cached,
                (int) data_get($usage, 'completion_tokens_details.reasoning_tokens', 0),
            ),
            'steps' => 1,
        ], [
            'input_text' => '[imagem de referência de UI] Analise esta imagem de referência de UI.',
            'output_text' => is_string($text) ? $text : null,
        ]));
    }
}
