<?php

declare(strict_types=1);

namespace App\Services\Activation;

/**
 * Painel de risco / comparativo ERP (passivo tributário estimado).
 */
final class ActivationPassivoDashboardService
{
    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $icmsAggregate
     * @return array<string, mixed>
     */
    public function fromReport(array $report, array $icmsAggregate): array
    {
        $findings = is_array($report['findings'] ?? null) ? $report['findings'] : [];
        $stats = is_array($report['stats'] ?? null) ? $report['stats'] : [];

        $intrinsic = 0;
        $simulated = 0;
        foreach ($findings as $finding) {
            if (! is_array($finding)) {
                continue;
            }
            $source = (string) ($finding['source'] ?? '');
            if ($source === 'xml_intrinsic' || $source === 'intrinsic') {
                $intrinsic++;
            }
            if ($source === 'tax_engine' || $source === 'simulation') {
                $simulated++;
            }
        }

        $noteCount = (int) ($report['emission_dashboard']['note_count'] ?? 0);
        $withFinding = count($findings);

        return [
            'findings_total' => $withFinding,
            'intrinsic_count' => $intrinsic,
            'simulated_divergence_count' => $simulated,
            'findings_share' => $noteCount > 0 ? bcdiv((string) $withFinding, (string) $noteCount, 4) : '0.0000',
            'by_severity' => [
                'high' => (int) ($stats['high'] ?? 0),
                'medium' => (int) ($stats['medium'] ?? 0),
                'low' => (int) ($stats['low'] ?? 0),
                'info' => (int) ($stats['info'] ?? 0),
            ],
            'icms' => $icmsAggregate,
            'passivo_sombra' => (string) ($icmsAggregate['prejuizo_estimado'] ?? '0.00'),
            'agent_summary' => $report['agent_summary'] ?? null,
            'charts' => [
                'severity' => [
                    'categories' => ['Alto', 'Médio', 'Baixo', 'Info'],
                    'data' => [
                        (int) ($stats['high'] ?? 0),
                        (int) ($stats['medium'] ?? 0),
                        (int) ($stats['low'] ?? 0),
                        (int) ($stats['info'] ?? 0),
                    ],
                ],
            ],
        ];
    }
}
