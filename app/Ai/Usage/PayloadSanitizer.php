<?php

namespace App\Ai\Usage;

use Illuminate\Support\Str;

/**
 * Prepara os textos de uma chamada de IA para gravação: mascara segredos e limita o tamanho.
 */
class PayloadSanitizer
{
    public function text(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        foreach ((array) config('ai_usage.redact_patterns', []) as $pattern) {
            $text = (string) preg_replace_callback(
                $pattern,
                fn (array $match) => isset($match[1]) && $match[1] !== '' ? $match[1].'"[REDACTED]"' : '[REDACTED]',
                $text,
            );
        }

        $limit = (int) config('ai_usage.max_payload_chars', 2_000_000);

        return mb_strlen($text) > $limit ? Str::substr($text, 0, $limit).'… [truncado]' : $text;
    }

    /**
     * @param  array<int|string, mixed>|null  $data
     * @return array<int|string, mixed>|null
     */
    public function structured(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        $json = $this->text(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : ['raw' => $json];
    }
}
