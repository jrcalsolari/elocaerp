<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationProcessedFileStates;

final class ActivationDiagnosticAggregationOrchestrator
{
    /**
     * @return array<string, mixed>
     */
    public function run(ActivationProject $project): array
    {
        $emission = new ActivationEmissionDashboardService;
        $items = new ActivationItemAnalyticsService;
        $logistics = new ActivationLogisticsAnalyticsService;
        $strategic = new ActivationStrategicInsightsService;
        $company = new ActivationCompanyFiscalProfileService;
        $cteCount = 0;

        ActivationFileChunkWalker::forProject(
            (string) $project->id,
            ActivationProcessedFileStates::successStateValues(),
            80,
            ['normalized', 'classification', 'divergences'],
            function (ActivationFile $file) use ($emission, $items, $logistics, $strategic, $company, &$cteCount): void {
                $normalized = $file->normalized ?? [];
                if (! is_array($normalized) || $normalized === []) {
                    return;
                }

                $kind = (string) ($normalized['document']['document_kind'] ?? '');
                if ($kind === 'cte') {
                    $cteCount++;
                }

                $emission->consume($file, $normalized);
                $items->consume($normalized);
                $logistics->consume($normalized);
                $strategic->consume($normalized);
                $company->consume($normalized);
            },
        );

        $company->finalize($project);

        return [
            'emission_dashboard' => $emission->toArray(),
            'item_analytics' => $items->toArray(),
            'logistics_analytics' => $logistics->toArray(),
            'strategic_insights' => $strategic->toArray(),
            'company_profile' => $company->toArray(),
            'metric_catalog' => [
                'emission_dashboard' => true,
                'item_analytics' => true,
                'logistics_analytics' => true,
                'strategic_insights' => true,
                'company_profile' => true,
                'transport_cte' => $cteCount > 0,
                'passivo' => true,
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
