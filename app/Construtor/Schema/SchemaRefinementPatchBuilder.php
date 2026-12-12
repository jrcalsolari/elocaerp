<?php

namespace App\Construtor\Schema;

/**
 * Ajustes simples de schema (título, layout mobile) sem depender da IA.
 */
class SchemaRefinementPatchBuilder
{
    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function tryApply(string $userMessage, array $schema): ?array
    {
        $headingPatch = $this->headingTitlePatch($userMessage, $schema);

        if ($headingPatch !== null) {
            return $headingPatch;
        }

        return $this->mobileFormColumnsPatch($userMessage, $schema);
    }

    public function successMessage(string $userMessage): string
    {
        if ($this->wantsHeadingChange($userMessage)) {
            return 'Atualizei o título principal da tela.';
        }

        if ($this->wantsMobileSingleColumn($userMessage)) {
            return 'Ajustei formulários, filtros e grids para uma coluna no mobile.';
        }

        return 'Atualizei a tela conforme solicitado.';
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function headingTitlePatch(string $userMessage, array $schema): ?array
    {
        $title = $this->extractQuotedTitle($userMessage);

        if ($title === null || ! $this->wantsHeadingChange($userMessage)) {
            return null;
        }

        $headingId = $this->firstHeadingId($schema);

        if ($headingId === null) {
            return null;
        }

        return PatchApplier::apply($schema, [
            'operations' => [
                [
                    'action' => 'update',
                    'id' => $headingId,
                    'changes' => ['text' => $title],
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function mobileFormColumnsPatch(string $userMessage, array $schema): ?array
    {
        if (! $this->wantsMobileSingleColumn($userMessage)) {
            return null;
        }

        $operations = [];

        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') !== 'form') {
                continue;
            }

            $id = $component['id'] ?? null;

            if (! is_string($id) || $id === '') {
                continue;
            }

            if ((int) ($component['columns'] ?? 0) === 1) {
                continue;
            }

            $operations[] = [
                'action' => 'update',
                'id' => $id,
                'changes' => ['columns' => 1],
            ];
        }

        if ($operations === []) {
            return null;
        }

        return PatchApplier::apply($schema, ['operations' => $operations]);
    }

    private function wantsHeadingChange(string $message): bool
    {
        $normalized = mb_strtolower($message);

        return preg_match('/\b(altere|alterar|mude|mudar|troque|trocar)\b.*\bt[ií]tulo/u', $normalized) === 1
            || preg_match('/\bt[ií]tulo principal\b/u', $normalized) === 1;
    }

    private function wantsMobileSingleColumn(string $message): bool
    {
        $normalized = mb_strtolower($message);

        return preg_match('/\b(mobile|celular|responsiv)/u', $normalized) === 1
            && preg_match('/\b(uma coluna|campo por linha|um campo)/u', $normalized) === 1;
    }

    private function extractQuotedTitle(string $message): ?string
    {
        if (preg_match('/["\xE2\x80\x9C]([^"\xE2\x80\x9D]+)["\xE2\x80\x9D]/u', $message, $matches)) {
            return trim($matches[1]);
        }

        if (preg_match('/"([^"]+)"/u', $message, $matches)) {
            return trim($matches[1]);
        }

        if (preg_match('/para\s+(.+?)\s*$/u', $message, $matches)) {
            $candidate = trim($matches[1], " \t\n\r\0\x0B\"'");

            if ($candidate !== '' && mb_strlen($candidate) < 120) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function firstHeadingId(array $schema): ?string
    {
        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') === 'heading') {
                $id = $component['id'] ?? null;

                if (is_string($id) && $id !== '') {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $components
     * @return list<array<string, mixed>>
     */
    private function flattenComponents(array $components): array
    {
        $flat = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $flat[] = $component;

            if (isset($component['components']) && is_array($component['components'])) {
                $flat = array_merge($flat, $this->flattenComponents($component['components']));
            }
        }

        return $flat;
    }
}
