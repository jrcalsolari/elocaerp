<?php

declare(strict_types=1);

namespace App\Support\Activation;

/**
 * Blocos de diagnóstico derivados do XML (pós-coleta); não devem ser apagados
 * quando apenas a simulação fiscal / achados são reexecutados.
 */
final class ActivationFiscalAnalysisReportPreserver
{
    /** @var list<string> */
    public const PRESERVED_ROOT_KEYS = [
        'emission_dashboard',
        'item_analytics',
        'logistics_analytics',
        'strategic_insights',
        'company_profile',
        'metric_catalog',
        'passivo_dashboard',
        'company_context_narrative',
        'post_collection',
        'diagnosis_corrections',
        'specialist_reviews',
    ];

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public static function preservedBlocks(array $report): array
    {
        $out = [];

        foreach (self::PRESERVED_ROOT_KEYS as $key) {
            if (array_key_exists($key, $report)) {
                $out[$key] = $report[$key];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public static function mergePreservingDiagnosticBlocks(array $report, array $existing): array
    {
        return array_merge(self::preservedBlocks($existing), $report);
    }
}
