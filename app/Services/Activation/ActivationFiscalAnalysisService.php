<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFiscalReviewStatus;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationExecution;
use App\Support\Activation\ActivationFiscalAnalysisReportPreserver;
use Throwable;

final class ActivationFiscalAnalysisService
{
    public function __construct(
        private readonly ActivationFiscalAuditService $audit,
        private readonly ActivationFiscalProposalBuilder $proposalBuilder,
        private readonly ActivationFiscalGateService $gate,
        private readonly ActivationProjectProgressBroadcaster $progressBroadcaster,
        private readonly ActivationFiscalFindingPruneService $findingPrune,
        private readonly ActivationFiscalDiagnosisNarrative $narrative,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(string $projectId, ?string $userId = null, bool $invokeAgent = true): array
    {
        return ActivationExecution::run(function () use ($projectId, $userId) {
            $project = ActivationProject::query()->findOrFail($projectId);

            $existingReport = is_array($project->fiscal_analysis_report) ? $project->fiscal_analysis_report : [];

            $prunedFindings = $this->findingPrune->pruneObsoletePrerequisites($project);

            $runningReport = ActivationFiscalAnalysisReportPreserver::mergePreservingDiagnosticBlocks([
                'status' => 'running',
                'run_at' => now()->toIso8601String(),
                'run_by' => $userId,
                'findings' => [],
                'stats' => [],
                'prerequisites' => [],
                'agent_summary' => null,
            ], $existingReport);

            $project->update([
                'fiscal_analysis_report' => $runningReport,
                'fiscal_review_status' => ActivationFiscalReviewStatus::Running,
            ]);

            $this->progressBroadcaster->dispatch($projectId, null, 'fiscal_analysis_started');

            $audit = $this->audit->auditProject($project);
            $findings = $audit['findings'];
            $coverage = (string) ($audit['coverage'] ?? 'tax_comparison');

            $taxFindings = array_values(array_filter(
                $findings,
                static fn (array $finding): bool => ($finding['phase'] ?? '') !== 'xml_intrinsic'
                    && ! in_array($finding['code'] ?? '', ['prerequisite_product', 'prerequisite_branch', 'prerequisite_nature'], true),
            ));

            $proposalsCount = $this->proposalBuilder->buildFromFindings($project, $taxFindings);

            $draftReport = ActivationFiscalAnalysisReportPreserver::mergePreservingDiagnosticBlocks([
                'coverage' => $coverage,
                'findings' => $findings,
                'stats' => $audit['stats'],
            ], $existingReport);

            $agentSummary = $this->narrative->compose($draftReport);

            $report = ActivationFiscalAnalysisReportPreserver::mergePreservingDiagnosticBlocks([
                'status' => 'completed',
                'coverage' => $coverage,
                'run_at' => now()->toIso8601String(),
                'run_by' => $userId,
                'findings' => $findings,
                'stats' => array_merge($audit['stats'], [
                    'proposals_upserted' => $proposalsCount,
                    'obsolete_findings_pruned' => $prunedFindings,
                ]),
                'prerequisites' => $audit['prerequisites'],
                'agent_summary' => $agentSummary,
            ], $existingReport);

            $project->update([
                'fiscal_analysis_report' => $report,
                'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
                'fiscal_review_completed_at' => now(),
            ]);

            $project = $project->fresh();
            $this->gate->promoteStructuralDraftsToReady($project);
            $this->gate->promoteImportWaveDraftsToReady($project);

            $this->progressBroadcaster->dispatch($projectId, null, 'fiscal_analysis_completed');

            return $report;
        });
    }

    public function markFailed(ActivationProject $project, Throwable $exception): void
    {
        $failedReport = array_merge($project->fiscal_analysis_report ?? [], [
            'status' => 'failed',
            'error' => $exception->getMessage(),
            'run_at' => now()->toIso8601String(),
        ]);

        $project->update([
            'fiscal_analysis_report' => $failedReport,
            'fiscal_review_status' => ActivationFiscalReviewStatus::Failed,
        ]);

        $this->progressBroadcaster->dispatch((string) $project->id, null, 'fiscal_analysis_failed');
    }
}
