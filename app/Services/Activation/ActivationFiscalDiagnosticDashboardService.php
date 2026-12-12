<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationFiscalAnalysisReportPreserver;
use App\Support\Activation\ActivationProcessedFileStates;
use App\Support\Activation\DecimalScale;

final class ActivationFiscalDiagnosticDashboardService
{
    public function __construct(
        private readonly ActivationDiagnosticAggregationOrchestrator $aggregationOrchestrator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forProject(ActivationProject $project): array
    {
        $project = $this->ensureXmlAggregatesWhenMissing($project);

        $projectId = (string) $project->id;

        $icmsXml = '0.00';
        $noteCount = 0;

        ActivationFileChunkWalker::forProject(
            $projectId,
            ActivationProcessedFileStates::successStateValues(),
            100,
            ['normalized'],
            function (ActivationFile $file) use (&$icmsXml, &$noteCount) {
                $normalized = $file->normalized ?? [];
                $amount = (string) ($normalized['totals']['icms_tot']['vICMS'] ?? '0');
                $icmsXml = DecimalScale::sum([$icmsXml, $amount], 2);
                $noteCount++;
            },
        );

        $report = $project->fiscal_analysis_report ?? [];
        $totals = is_array($report['totals'] ?? null) ? $report['totals'] : [];
        $hasSimulation = array_key_exists('icms_simulated', $totals);
        $simulated = $hasSimulation ? (string) $totals['icms_simulated'] : '0.00';
        $delta = $hasSimulation ? bcsub($icmsXml, $simulated, 2) : '0.00';

        $postCollection = $report['post_collection'] ?? [];

        return [
            'coverage' => 'aggregate',
            'note_count' => $noteCount,
            'tax_matrix_sample' => $postCollection['tax_matrix']['sample'] ?? [],
            'tax_matrix_groups' => $postCollection['tax_matrix']['groups'] ?? 0,
            'post_collection_status' => $postCollection['status'] ?? null,
            'ncm_summary' => $postCollection['ncm'] ?? null,
            'emission_dashboard' => $report['emission_dashboard'] ?? null,
            'item_analytics' => $report['item_analytics'] ?? null,
            'logistics_analytics' => $report['logistics_analytics'] ?? null,
            'strategic_insights' => $report['strategic_insights'] ?? null,
            'company_profile' => $report['company_profile'] ?? null,
            'passivo_dashboard' => $report['passivo_dashboard'] ?? null,
            'company_context_narrative' => $report['company_context_narrative'] ?? null,
            'metric_catalog' => $report['metric_catalog'] ?? null,
            'icms' => [
                'xml' => $icmsXml,
                'simulated' => $simulated,
                'delta' => $delta,
                'prejuizo_estimado' => $hasSimulation && bccomp($delta, '0', 2) > 0 ? $delta : '0.00',
                'economia_estimada' => $hasSimulation && bccomp($delta, '0', 2) < 0 ? ltrim($delta, '-') : '0.00',
            ],
            'fiscal_review_status' => $project->fiscal_review_status?->value,
            'report_status' => $report['status'] ?? null,
        ];
    }

    private function ensureXmlAggregatesWhenMissing(ActivationProject $project): ActivationProject
    {
        $report = is_array($project->fiscal_analysis_report) ? $project->fiscal_analysis_report : [];

        if (($report['emission_dashboard']['note_count'] ?? 0) > 0
            && ($report['emission_dashboard']['chart_basis'] ?? null) === 'xml_values'
            && ($report['item_analytics']['identity'] ?? null) === 'xml_sku') {
            return $project;
        }

        $projectId = (string) $project->id;
        $hasNormalized = false;

        ActivationFileChunkWalker::forProject(
            $projectId,
            ActivationProcessedFileStates::successStateValues(),
            40,
            ['normalized'],
            function (ActivationFile $file) use (&$hasNormalized): void {
                if (is_array($file->normalized) && $file->normalized !== []) {
                    $hasNormalized = true;
                }
            },
        );

        if (! $hasNormalized) {
            return $project;
        }

        $aggregates = $this->aggregationOrchestrator->run($project->fresh());

        $merged = array_merge(
            $report,
            array_intersect_key($aggregates, array_flip(ActivationFiscalAnalysisReportPreserver::PRESERVED_ROOT_KEYS)),
        );

        $project->update(['fiscal_analysis_report' => $merged]);

        return $project->fresh();
    }
}
