<?php

namespace App\Services\Construtor;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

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

        $response = Http::withToken($key)
            ->timeout(20)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => config('construtor.model', 'gpt-4o-mini'),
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
}
