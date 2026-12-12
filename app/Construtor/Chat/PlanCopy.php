<?php

namespace App\Construtor\Chat;

final class PlanCopy
{
    /**
     * Plano em linguagem de produto: o usuário leigo vê o que a tela faz, não como o sistema faz.
     */
    public static function forUser(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/```[\s\S]*?```/', '', $text) ?? $text;

        $kept = [];

        foreach (explode("\n", $text) as $line) {
            $clean = self::cleanLine($line);

            if ($clean === null) {
                continue;
            }

            $kept[] = $clean;
        }

        return self::rewriteProductLanguage(
            trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)) ?? ''),
        );
    }

    private static function rewriteProductLanguage(string $text): string
    {
        return str_ireplace(
            [
                'Pie Charts',
                'Bar Charts',
                'Line Charts',
                'Métricas Numéricas',
            ],
            [
                'Gráficos de pizza',
                'Gráficos de barras',
                'Gráficos de linha',
                'Números',
            ],
            $text,
        );
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array{content: string, metadata: array<string, mixed>}
     */
    public static function presentAssistant(string $content, ?array $metadata): array
    {
        $metadata ??= [];
        $isPlan = ($metadata['mode'] ?? null) === 'plan'
            || ($metadata['awaitingConfirmation'] ?? false)
            || filled($metadata['planMarkdown'] ?? null);

        $plan = self::forUser((string) ($metadata['planMarkdown'] ?? ''));
        $metadata['planMarkdown'] = $plan !== '' ? $plan : null;

        if ($isPlan) {
            return [
                'content' => PlanPrompt::assistantMessage($content, $plan),
                'metadata' => $metadata,
            ];
        }

        return [
            'content' => self::forUser($content),
            'metadata' => $metadata,
        ];
    }

    private static function cleanLine(string $line): ?string
    {
        if (trim($line) === '') {
            return '';
        }

        preg_match('/^(\s*(?:#{1,3}|\d+\.|[-*–])\s+)?(.*)$/u', $line, $parts);
        $prefix = $parts[1] ?? '';
        $content = trim((string) ($parts[2] ?? $line));

        if (self::isTechnicalHeading($content) || self::isTechnicalLine($content)) {
            return null;
        }

        $clean = preg_replace('/`+/', '', $content) ?? $content;
        $clean = preg_replace('#https?://\S+#i', '', $clean) ?? $clean;
        $clean = preg_replace('#/api/v1/[^\s,)]+#i', '', $clean) ?? $clean;
        $clean = preg_replace('#\b(pages/)?[A-Za-z0-9_-]+/Page\.tsx\b#', '', $clean) ?? $clean;
        $clean = preg_replace(
            '/\b(requestApi|Highcharts|DataTable|Chart|Metric|KanbanBoard|KanbanColumn|KanbanCard|CompactFormModal|ModuleTabsShell|filesJson|schemaOperationsJson|useState|useEffect|useMemo|per_page|PrimaryButton|SecondaryButton|DangerButton|TextInput|InputLabel|InputError|MetricCard|DefaultKanbanCardBody|formatMoney)\b/u',
            '',
            $clean,
        ) ?? $clean;
        $clean = preg_replace('/\bext_[a-z0-9_]+\b/u', '', $clean) ?? $clean;
        $clean = trim(preg_replace('/\s{2,}/', ' ', $clean) ?? $clean);
        // Não incluir * no trim — preserva **negrito** do markdown do plano.
        $clean = trim($clean, " \t-–:+");

        if ($clean === '' || preg_match('/\p{L}/u', $clean) !== 1 || self::isTechnicalLine($clean) || self::isTechnicalHeading($clean)) {
            return null;
        }

        return rtrim($prefix.$clean);
    }

    private static function isTechnicalHeading(string $line): bool
    {
        return preg_match(
            '/^(endpoints?|rotas?|apis?|integração|persistência|próximos passos|objetivo da tela|layout( técnico)?|estado e interações|estado|stack|http|tsx|query|componentes?|kanbanboard|colunas dinâmicas|movimentação de cartões)\b/iu',
            $line,
        ) === 1;
    }

    private static function isTechnicalLine(string $line): bool
    {
        return preg_match(
            '#/api/v1/|\b(requestApi|filesJson|Page\.tsx|per_page|useState|useEffect|useMemo|endpoint|Highcharts)\b|\b(GET|POST|PATCH|PUT|DELETE)\s+/|\b(GET|POST|PATCH|PUT|DELETE)\s+`|\b(grid\s+\d|grid para|2x2|confirmação destrutiva)\b#i',
            $line,
        ) === 1;
    }
}
