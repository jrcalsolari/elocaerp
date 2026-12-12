<?php

namespace App\Construtor\Agents;

class StructuredOutputNormalizer
{
    /**
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>|null
     */
    public function normalize(array $structured, ?string $text = null): ?array
    {
        $structured = $this->coerceStructuredScalars($structured);
        $structured = $this->inferMode($structured);

        if (isset($structured['mode']) && filled($structured['mode'])) {
            return $this->fromWrappedOutput($structured);
        }

        if ($this->looksLikePageSchema($structured)) {
            return [
                'assistantMessage' => is_string($structured['assistantMessage'] ?? null)
                    ? $structured['assistantMessage']
                    : null,
                'mode' => 'create',
                'impossible' => false,
                'impossibleReason' => null,
                'schema' => $this->extractPageSchema($structured),
                'patch' => null,
            ];
        }

        if (isset($structured['operations']) && is_array($structured['operations'])) {
            return [
                'assistantMessage' => is_string($structured['assistantMessage'] ?? null)
                    ? $structured['assistantMessage']
                    : null,
                'mode' => 'patch',
                'impossible' => false,
                'impossibleReason' => null,
                'schema' => null,
                'patch' => $structured,
            ];
        }

        if ($text !== null) {
            $decoded = $this->tryDecodeJson($text);

            if ($decoded !== null) {
                $recovered = $this->normalize($decoded);

                if ($recovered !== null) {
                    return $recovered;
                }
            }

            $recoveredFromPartial = $this->tryRecoverPartialJson($text);

            if ($recoveredFromPartial !== null) {
                return $recoveredFromPartial;
            }

            return $this->fallbackFromPlainText($text);
        }

        return null;
    }

    /**
     * OpenAI às vezes devolve campos opcionais como null; normaliza para string vazia omitida.
     *
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>
     */
    private function coerceStructuredScalars(array $structured): array
    {
        foreach (['mode', 'assistantMessage', 'impossibleReason', 'planMarkdown', 'planTechnicalMarkdown', 'filesJson', 'operationsJson', 'schemaOperationsJson'] as $key) {
            if (array_key_exists($key, $structured) && $structured[$key] === null) {
                unset($structured[$key]);
            }
        }

        return $structured;
    }

    /**
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>
     */
    private function fromWrappedOutput(array $structured): array
    {
        if (in_array($structured['mode'] ?? '', ['plan', 'patch', 'explain'], true)
            && ! isset($structured['schemaJson'])) {
            return [
                'assistantMessage' => $structured['assistantMessage'] ?? null,
                'mode' => $structured['mode'],
                'impossible' => (bool) ($structured['impossible'] ?? false),
                'impossibleReason' => $structured['impossibleReason'] ?? null,
                'planMarkdown' => $structured['planMarkdown'] ?? null,
                'planTechnicalMarkdown' => $structured['planTechnicalMarkdown'] ?? null,
                'schema' => null,
                'patch' => null,
                'files' => $this->decodeFiles($structured['filesJson'] ?? $structured['files'] ?? null),
                'operations' => $this->decodeOperations($structured['operationsJson'] ?? $structured['operations'] ?? null),
                'schemaOperations' => $this->decodeSchemaOperations(
                    $structured['schemaOperationsJson'] ?? $structured['schemaOperations'] ?? null,
                ),
            ];
        }

        $schema = $this->decodePayload($structured['schemaJson'] ?? null);
        $patch = $this->decodePayload($structured['patchJson'] ?? null);

        if ($schema === null && $this->looksLikePageSchema($structured)) {
            $schema = $this->extractPageSchema($structured);
        }

        return [
            'assistantMessage' => $structured['assistantMessage'] ?? null,
            'mode' => $structured['mode'],
            'impossible' => (bool) ($structured['impossible'] ?? false),
            'impossibleReason' => $structured['impossibleReason'] ?? null,
            'planMarkdown' => $structured['planMarkdown'] ?? null,
            'planTechnicalMarkdown' => $structured['planTechnicalMarkdown'] ?? null,
            'schema' => $schema,
            'patch' => $patch,
            'files' => null,
            'operations' => null,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function decodeFiles(mixed $payload): ?array
    {
        if (is_array($payload) && $payload !== []) {
            $decoded = $payload;
        } else {
            $decoded = $this->decodePayload($payload);
        }

        if ($decoded === null) {
            return null;
        }

        if (array_is_list($decoded)) {
            $files = [];

            foreach ($decoded as $item) {
                if (is_array($item) && isset($item['path'], $item['content'])) {
                    $files[(string) $item['path']] = (string) $item['content'];
                }
            }

            return $files !== [] ? $files : null;
        }

        $files = [];

        foreach ($decoded as $path => $content) {
            if (is_string($path) && is_string($content) && $path !== '') {
                $files[$path] = $content;
            }
        }

        return $files !== [] ? $files : null;
    }

    /**
     * Recupera arquivos quando filesJson veio vazio ou ilegível no structured output.
     *
     * @return array<string, string>|null
     */
    public function recoverFilesFromText(?string $text, string $pageId): ?array
    {
        if (! is_string($text) || ! filled(trim($text))) {
            return null;
        }

        if (preg_match('/"filesJson"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $text, $match) === 1) {
            try {
                $filesJson = json_decode('"'.$match[1].'"', true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $filesJson = null;
            }

            if (is_string($filesJson)) {
                $files = $this->decodeFiles($filesJson);

                if ($files !== null) {
                    return $files;
                }
            }
        }

        if (preg_match('/```(?:tsx|typescript|jsx|javascript)\s*\n([\s\S]*?)```/i', $text, $match) === 1) {
            $content = trim($match[1]);

            if (str_contains($content, 'export default')) {
                return ["pages/{$pageId}/Page.tsx" => $content];
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function decodeSchemaOperations(mixed $payload): ?array
    {
        if (is_array($payload) && array_is_list($payload)) {
            return $payload;
        }

        $decoded = $this->decodePayload($payload);

        if ($decoded === null) {
            return null;
        }

        return array_is_list($decoded) ? $decoded : null;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function decodeOperations(mixed $payload): ?array
    {
        if (is_array($payload) && $payload !== []) {
            if (isset($payload['operations']) && is_array($payload['operations'])) {
                return $payload['operations'];
            }

            if (array_is_list($payload)) {
                return $payload;
            }
        }

        $decoded = $this->decodePayload($payload);

        if ($decoded === null) {
            return null;
        }

        if (isset($decoded['operations']) && is_array($decoded['operations'])) {
            return $decoded['operations'];
        }

        return array_is_list($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodePayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (! is_string($payload) || ! filled($payload)) {
            return null;
        }

        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function looksLikePageSchema(array $data): bool
    {
        return isset($data['layout']['type'], $data['layout']['components'])
            && is_array($data['layout']['components']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractPageSchema(array $data): array
    {
        return [
            'name' => $data['name'] ?? 'Tela',
            'description' => $data['description'] ?? '',
            'layout' => $data['layout'],
        ];
    }

    /**
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>
     */
    private function inferMode(array $structured): array
    {
        if (isset($structured['mode']) && filled($structured['mode'])) {
            return $structured;
        }

        if ((isset($structured['planMarkdown']) && filled($structured['planMarkdown']))
            || (isset($structured['planTechnicalMarkdown']) && filled($structured['planTechnicalMarkdown']))) {
            $structured['mode'] = 'plan';

            return $structured;
        }

        if (isset($structured['filesJson']) || isset($structured['files']) || isset($structured['operationsJson'])) {
            $structured['mode'] = 'patch';

            return $structured;
        }

        if (isset($structured['schemaOperationsJson']) || isset($structured['schemaOperations'])) {
            $structured['mode'] = 'patch';

            return $structured;
        }

        $assistantMessage = trim((string) ($structured['assistantMessage'] ?? ''));

        if ($assistantMessage !== '') {
            $structured['mode'] = $this->looksLikePlanText($assistantMessage) ? 'plan' : 'explain';

            if ($structured['mode'] === 'plan' && ! filled($structured['planMarkdown'] ?? null)) {
                $structured['planMarkdown'] = $assistantMessage;
            }

            return $structured;
        }

        return $structured;
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackFromPlainText(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return [
                'assistantMessage' => 'Não consegui interpretar a resposta da IA.',
                'mode' => 'explain',
                'impossible' => true,
                'impossibleReason' => 'Resposta estruturada inválida.',
            ];
        }

        // Texto que é só JSON truncado/ilegível não deve virar mensagem ao usuário.
        if (str_starts_with($text, '{') && $this->tryDecodeJson($text) === null) {
            $partial = $this->tryRecoverPartialJson($text);

            if ($partial !== null) {
                return $partial;
            }

            return [
                'assistantMessage' => 'Não consegui interpretar a resposta da IA.',
                'mode' => 'explain',
                'impossible' => true,
                'impossibleReason' => 'Resposta estruturada inválida.',
            ];
        }

        $isPlan = $this->looksLikePlanText($text);

        return [
            'assistantMessage' => $text,
            'mode' => $isPlan ? 'plan' : 'explain',
            'impossible' => false,
            'impossibleReason' => null,
            'planMarkdown' => $isPlan ? $text : null,
            'schema' => null,
            'patch' => null,
            'files' => null,
            'operations' => null,
            'schemaOperations' => null,
        ];
    }

    private function looksLikePlanText(string $text): bool
    {
        $normalized = mb_strtolower($text);

        return preg_match('/^#{1,3}\s/m', $text) === 1
            || str_contains($normalized, 'posso montar')
            || str_contains($normalized, 'o que você vai ver')
            || str_contains($normalized, 'o que poderá fazer')
            || (str_contains($normalized, 'plano') && ! str_starts_with(trim($text), '{'));
    }

    /**
     * Recupera campos úteis de JSON truncado (ex.: max tokens no meio do filesJson).
     *
     * @return array<string, mixed>|null
     */
    private function tryRecoverPartialJson(string $text): ?array
    {
        $text = trim($text);

        if ($text === '' || ! str_starts_with($text, '{')) {
            return null;
        }

        $assistantMessage = $this->extractJsonStringField($text, 'assistantMessage');
        $mode = $this->extractJsonStringField($text, 'mode');
        $planMarkdown = $this->extractJsonStringField($text, 'planMarkdown');
        $planTechnicalMarkdown = $this->extractJsonStringField($text, 'planTechnicalMarkdown');

        if ($assistantMessage === null && $planMarkdown === null && $mode === null) {
            return null;
        }

        $structured = array_filter([
            'assistantMessage' => $assistantMessage,
            'mode' => $mode,
            'planMarkdown' => $planMarkdown,
            'planTechnicalMarkdown' => $planTechnicalMarkdown,
            'impossible' => false,
        ], fn ($value) => $value !== null);

        $normalized = $this->normalize($structured);

        if ($normalized === null || ($normalized['impossible'] ?? false) === true) {
            return null;
        }

        return $normalized;
    }

    private function extractJsonStringField(string $json, string $field): ?string
    {
        if (preg_match('/"'.$field.'"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $json, $match) !== 1) {
            return null;
        }

        try {
            $decoded = json_decode('"'.$match[1].'"', true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_string($decoded) && filled($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function tryDecodeJson(string $text): ?array
    {
        $text = trim($text);

        if ($text === '' || ! str_starts_with($text, '{')) {
            return null;
        }

        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
