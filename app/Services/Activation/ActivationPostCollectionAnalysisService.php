<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFiscalReviewStatus;
use App\Models\ActivationProject;
use App\Services\Activation\Specialists\ActivationDiagnosisSpecialistBoard;
use App\Support\Activation\ActivationExecution;
use Throwable;

final class ActivationPostCollectionAnalysisService
{
    public function __construct(
        private readonly ActivationNcmValidationService $ncm,
        private readonly ActivationTaxConsistencyService $taxConsistency,
        private readonly ActivationDiagnosticAggregationOrchestrator $diagnosticAggregation,
        private readonly ActivationFiscalAnalysisService $fiscalAnalysis,
        private readonly ActivationFiscalDiagnosticDashboardService $diagnosticDashboard,
        private readonly ActivationPassivoDashboardService $passivoDashboard,
        private readonly ActivationCompanyContextService $companyContext,
        private readonly ActivationProjectProgressBroadcaster $progress,
        private readonly ActivationDiagnosisCorrectionService $corrections,
        private readonly ActivationFiscalDiagnosisNarrative $narrative,
        private readonly ActivationDiagnosisSpecialistBoard $specialists,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(string $projectId, ?string $userId, bool $invokeFiscalAgent = true): array
    {
        return ActivationExecution::run(function () use ($projectId, $userId, $invokeFiscalAgent) {
            $project = ActivationProject::query()->findOrFail($projectId);

            $this->updateTask($project, 'post_collection', 'Diagnóstico pós-coleta', 5);

            $postCollection = [
                'status' => 'running',
                'started_at' => now()->toIso8601String(),
                'ncm' => null,
                'tax_matrix' => null,
                'tax_findings_count' => 0,
            ];

            $report = $project->fiscal_analysis_report ?? [];
            $report['post_collection'] = $postCollection;
            $project->update([
                'fiscal_analysis_report' => $report,
                'fiscal_review_status' => ActivationFiscalReviewStatus::Running,
            ]);

            try {
                $this->updateTask($project, 'ncm_validation', 'Validando NCMs do lote', 25);
                $ncmResult = $this->ncm->runForProject($project);

                $this->updateTask($project, 'tax_matrix', 'Matriz tributária', 50);
                $taxResult = $this->taxConsistency->analyze($project->fresh());

                $this->updateTask($project, 'corrections', 'Corrigindo propostas a partir do XML', 55);
                $corrections = $this->corrections->apply($project->fresh(), $ncmResult['rows'], $taxResult['matrix']);

                $report = $project->fresh()->fiscal_analysis_report ?? [];
                $report['diagnosis_corrections'] = $corrections;
                $project->update(['fiscal_analysis_report' => $report]);

                $this->updateTask($project, 'dashboards', 'Agregando painéis fiscais', 60);
                $aggregates = $this->diagnosticAggregation->run($project->fresh());

                $postCollection = [
                    'status' => 'completed',
                    'finished_at' => now()->toIso8601String(),
                    'ncm' => [
                        'codes_checked' => count($ncmResult['rows']),
                        'proposals' => $ncmResult['proposals'],
                    ],
                    'tax_matrix' => [
                        'groups' => count($taxResult['matrix']),
                        'sample' => array_slice($taxResult['matrix'], 0, 40),
                        'matrix' => $taxResult['matrix'],
                    ],
                    'tax_findings_count' => count($taxResult['findings']),
                    'tax_proposals' => $taxResult['proposals'],
                ];

                $report = $project->fresh()->fiscal_analysis_report ?? [];
                $report['post_collection'] = $postCollection;
                $report = array_merge($report, $aggregates);
                $project->update(['fiscal_analysis_report' => $report]);

                $this->updateTask($project, 'fiscal_engine', 'Comparação com motor fiscal', 75);

                $fiscalReport = $this->fiscalAnalysis->run(
                    $projectId,
                    $userId,
                    $invokeFiscalAgent && ! app()->runningUnitTests(),
                );

                $merged = array_merge($aggregates, $fiscalReport, [
                    'post_collection' => $postCollection,
                ]);

                $dash = $this->diagnosticDashboard->forProject($project);
                $merged['diagnosis_corrections'] = $corrections;
                $merged['specialist_reviews'] = $this->specialists->compose(
                    $ncmResult['rows'],
                    $taxResult['findings'],
                    is_array($fiscalReport['findings'] ?? null) ? $fiscalReport['findings'] : [],
                );
                $merged['agent_summary'] = $merged['specialist_reviews']['headline'];
                $merged['agent_summary_detail'] = $this->narrative->compose($merged, $dash['icms']);
                $merged['passivo_dashboard'] = $this->passivoDashboard->fromReport($merged, $dash['icms']);
                $merged['passivo_dashboard']['agent_summary'] = $merged['agent_summary'];

                $noteCount = (int) ($merged['emission_dashboard']['note_count'] ?? 0);
                $simulatedCount = (int) ($merged['passivo_dashboard']['simulated_divergence_count'] ?? 0);
                $merged['emission_dashboard']['simulated_divergence_count'] = $simulatedCount;
                $merged['emission_dashboard']['simulated_divergence_share'] = $noteCount > 0
                    ? bcdiv((string) $simulatedCount, (string) $noteCount, 4)
                    : '0.0000';

                $this->updateTask($project, 'company_context', 'Perfil e leitura executiva', 92);
                $merged['company_context_narrative'] = $this->companyContext->build($project->fresh(), $merged);

                $project->update(['fiscal_analysis_report' => $merged]);

                $this->updateTask($project, 'done', 'Diagnóstico concluído', 100);
                $this->progress->dispatch($projectId, null, 'post_collection_completed');

                return $merged;
            } catch (Throwable $exception) {
                $postCollection['status'] = 'failed';
                $postCollection['error'] = $exception->getMessage();
                $report['post_collection'] = $postCollection;
                $project->update(['fiscal_analysis_report' => $report]);
                $this->fiscalAnalysis->markFailed($project->fresh(), $exception);

                throw $exception;
            }
        });
    }

    private function updateTask(ActivationProject $project, string $phase, string $label, int $percent): void
    {
        $project->update([
            'long_running_task' => [
                'type' => 'post_collection_analysis',
                'phase' => $phase,
                'label' => $label,
                'percent' => $percent,
                'updated_at' => now()->toIso8601String(),
            ],
        ]);

        $this->progress->dispatch((string) $project->id, null, 'post_collection_progress');
    }
}
