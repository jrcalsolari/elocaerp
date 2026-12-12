<?php

namespace App\Support\PrintLayouts;

/**
 * Normaliza a saída estruturada do copilot de layout (mais tolerante que o decode estrito).
 */
final class PrintLayoutStructuredNormalizer
{
    /**
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>|null
     */
    public static function normalize(array $structured, ?string $text = null): ?array
    {
        $fromStructured = self::fromArray($structured);
        if ($fromStructured !== null) {
            return $fromStructured;
        }

        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        foreach (self::candidateJsonPayloads($text) as $payload) {
            $decoded = self::tryDecode($payload);
            if ($decoded === null) {
                continue;
            }

            $recovered = self::fromArray($decoded);
            if ($recovered !== null) {
                return $recovered;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private static function fromArray(array $data): ?array
    {
        if ($data === []) {
            return null;
        }

        // Envelope padrão do schema do agente.
        if (isset($data['mode']) && is_string($data['mode'])) {
            $mode = $data['mode'];
            if (! in_array($mode, ['patch', 'replace', 'explain'], true)) {
                return null;
            }

            return [
                'assistantMessage' => is_string($data['assistantMessage'] ?? null) ? $data['assistantMessage'] : null,
                'mode' => $mode,
                'impossible' => filter_var($data['impossible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'impossibleReason' => is_string($data['impossibleReason'] ?? null) ? $data['impossibleReason'] : null,
                'design' => self::decodePayload($data['designJson'] ?? $data['design'] ?? null),
                'patch' => self::decodePayload($data['patchJson'] ?? $data['patch'] ?? null),
            ];
        }

        // Modelo devolveu o patch direto (sem envelope).
        if (isset($data['operations']) && is_array($data['operations'])) {
            return [
                'assistantMessage' => is_string($data['assistantMessage'] ?? null)
                    ? $data['assistantMessage']
                    : 'Atualizei o layout.',
                'mode' => 'patch',
                'impossible' => false,
                'impossibleReason' => null,
                'design' => null,
                'patch' => ['operations' => $data['operations']],
            ];
        }

        // Modelo devolveu o design completo direto.
        if (isset($data['body']['blocks']) || isset($data['page']['widthMm'])) {
            return [
                'assistantMessage' => is_string($data['assistantMessage'] ?? null)
                    ? $data['assistantMessage']
                    : 'Atualizei o layout.',
                'mode' => 'replace',
                'impossible' => false,
                'impossibleReason' => null,
                'design' => $data,
                'patch' => null,
            ];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function candidateJsonPayloads(string $text): array
    {
        $text = trim($text);
        $candidates = [];

        if (preg_match_all('/```(?:json)?\s*([\s\S]*?)```/i', $text, $matches) > 0) {
            foreach ($matches[1] as $block) {
                $candidates[] = trim($block);
            }
        }

        $candidates[] = $text;

        if (preg_match('/\{[\s\S]*\}/', $text, $match) === 1) {
            $candidates[] = $match[0];
        }

        return array_values(array_unique(array_filter($candidates, fn ($c) => $c !== '')));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function tryDecode(string $payload): ?array
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Tenta remover vírgulas finais comuns em JSON “quase válido”.
            $fixed = preg_replace('/,\s*([}\]])/', '$1', $payload) ?? $payload;
            try {
                $decoded = json_decode($fixed, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return null;
            }
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodePayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (! is_string($payload) || trim($payload) === '') {
            return null;
        }

        $decoded = self::tryDecode($payload);
        if ($decoded !== null) {
            return $decoded;
        }

        // patchJson veio como string JSON escapada duas vezes.
        try {
            $once = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            if (is_string($once)) {
                return self::tryDecode($once);
            }
        } catch (\JsonException) {
            return null;
        }

        return null;
    }
}
