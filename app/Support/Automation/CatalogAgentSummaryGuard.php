<?php

declare(strict_types=1);

namespace App\Support\Automation;

final class CatalogAgentSummaryGuard
{
    /** @var list<string> */
    private const EVASIVE_SNIPPETS = [
        'não foi possível identificar',
        'nao foi possivel identificar',
        'não consegui identificar',
        'nao consegui identificar',
        'não tenho acesso',
        'nao tenho acesso',
        'sem acesso aos dados',
        'não há dados suficientes',
        'nao ha dados suficientes',
        'investigação manual',
        'investigacao manual',
    ];

    public static function apply(string $modelSummary, CatalogAgentFactResult $facts): string
    {
        $summary = trim($modelSummary);

        if ($facts->count === 0) {
            return $summary !== '' ? $summary : $facts->summaryText;
        }

        if (self::isEvasive($summary)) {
            return $facts->summaryText;
        }

        if ($facts->requiredIdentifiers !== [] && ! self::mentionsIdentifiers($summary, $facts->requiredIdentifiers)) {
            return $facts->summaryText;
        }

        return $summary !== '' ? $summary : $facts->summaryText;
    }

    private static function isEvasive(string $summary): bool
    {
        if ($summary === '') {
            return true;
        }

        $normalized = mb_strtolower($summary);

        foreach (self::EVASIVE_SNIPPETS as $snippet) {
            if (str_contains($normalized, $snippet)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resumo composto (ex.: resumo da manhã) exige todos os identificadores; caso contrário, ao menos um.
     *
     * @param  list<string>  $identifiers
     */
    private static function mentionsIdentifiers(string $summary, array $identifiers): bool
    {
        $meaningful = array_values(array_filter(
            $identifiers,
            fn (string $id) => trim($id) !== '' && trim($id) !== '—',
        ));

        if ($meaningful === []) {
            return true;
        }

        $requireAll = count($meaningful) > 2;

        foreach ($meaningful as $identifier) {
            $found = str_contains($summary, trim($identifier));

            if ($requireAll) {
                if (! $found) {
                    return false;
                }
            } elseif ($found) {
                return true;
            }
        }

        return ! $requireAll && false;
    }
}
