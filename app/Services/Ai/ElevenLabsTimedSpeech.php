<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

class ElevenLabsTimedSpeech
{
    public function __construct(
        private readonly VoiceSpeechTextFormatter $speechFormatter,
    ) {}

    /**
     * @return array{audio_base64: string, mime: string, spoken_text: string, words: array<int, array{text: string, start: float, end: float}>}
     */
    public function synthesize(string $text): array
    {
        $spokenText = $this->speechFormatter->format($text);

        $apiKey = config('ai.providers.eleven.key');

        if (blank($apiKey)) {
            throw new \RuntimeException('ELEVENLABS_API_KEY não configurada.');
        }

        $voiceId = config('ai_assistant.cockpit.voice_id');

        if (blank($voiceId)) {
            $voiceId = 'XrExE9yKIg1WjnnlVkGX';
        }

        $model = config('ai_assistant.cockpit.tts_model', 'eleven_flash_v2_5');

        $payload = [
            'text' => $spokenText,
            'model_id' => $model,
            'voice_settings' => config('ai_assistant.cockpit.tts_voice_settings'),
        ];

        if ($language = config('ai_assistant.cockpit.tts_language')) {
            $payload['language_code'] = $language;
        }

        $baseUrl = rtrim((string) config('ai.providers.eleven.url', 'https://api.elevenlabs.io/v1'), '/');

        $headers = array_merge(
            [
                'xi-api-key' => $apiKey,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            config('ai.providers.eleven.headers', []),
        );

        $response = Http::withHeaders($headers)
            ->timeout(60)
            ->post("{$baseUrl}/text-to-speech/{$voiceId}/with-timestamps", $payload)
            ->throw();

        $payload = $response->json();
        $alignment = $payload['alignment'] ?? [];
        $characters = $alignment['characters'] ?? [];
        $starts = $alignment['character_start_times_seconds'] ?? [];
        $ends = $alignment['character_end_times_seconds'] ?? [];

        return [
            'audio_base64' => $payload['audio_base64'] ?? base64_encode($response->body()),
            'mime' => 'audio/mpeg',
            'spoken_text' => $spokenText,
            'words' => $this->groupCharactersIntoWords($characters, $starts, $ends),
        ];
    }

    /**
     * @param  array<int, string>  $characters
     * @param  array<int, float|int>  $starts
     * @param  array<int, float|int>  $ends
     * @return array<int, array{text: string, start: float, end: float}>
     */
    private function groupCharactersIntoWords(array $characters, array $starts, array $ends): array
    {
        if ($characters === []) {
            return [];
        }

        $words = [];
        $buffer = '';
        $wordStart = null;
        $wordEnd = null;

        foreach ($characters as $index => $char) {
            $start = isset($starts[$index]) ? (float) $starts[$index] : 0.0;
            $end = isset($ends[$index]) ? (float) $ends[$index] : $start;

            if ($char === ' ' || $char === "\n") {
                if (trim($buffer) !== '') {
                    $words[] = [
                        'text' => trim($buffer),
                        'start' => $wordStart ?? $start,
                        'end' => $wordEnd ?? $end,
                    ];
                }

                $buffer = '';
                $wordStart = null;
                $wordEnd = null;

                continue;
            }

            if ($wordStart === null) {
                $wordStart = $start;
            }

            $buffer .= $char;
            $wordEnd = $end;
        }

        if (trim($buffer) !== '') {
            $words[] = [
                'text' => trim($buffer),
                'start' => $wordStart ?? 0.0,
                'end' => $wordEnd ?? 0.0,
            ];
        }

        return $words;
    }
}
