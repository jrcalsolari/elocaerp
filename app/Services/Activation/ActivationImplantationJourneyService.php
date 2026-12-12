<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationImplantationPhase;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Support\Activation\ActivationJourneySteps;
use App\Support\Activation\ActivationProcessedFileStates;

/**
 * Jornada do implantador — 6 etapas (Coleta → Diagnóstico → Propostas → Confirmação → Histórico → Resultado).
 */
final class ActivationImplantationJourneyService
{
    public function __construct(
        private readonly ActivationFiscalGateService $fiscalGate,
        private readonly ActivationProjectInsightsService $insights,
        private readonly ActivationImplantationPhaseService $phaseService,
        private readonly ActivationFileDismissalService $fileDismissal,
        private readonly ActivationXmlIntakeService $xmlIntake,
        private readonly ActivationImportFailureRecoveryService $importRecovery,
    ) {}

    /**
     * @return array{
     *   current_step: string,
     *   hint: string|null,
     *   implantation_phase: string,
     *   read_only: bool,
     *   nav: array{step_index: int, can_go_prev: bool, can_go_next: bool, next_blockers: list<string>, prev_step: string|null, next_step: string|null},
     *   steps: list<array{id: string, label: string, description: string, tab: string, status: string}>
     * }
     */
    public function forProject(ActivationProject $project): array
    {
        $insightBundle = $this->insights->forProject($project);
        $gate = $this->fiscalGate->summary($project);
        $queue = (int) ($insightBundle['processing_queue_count'] ?? 0);

        $processed = 0;

        foreach (ActivationProcessedFileStates::successStateValues() as $stateValue) {
            $processed += (int) ($insightBundle['files_by_state'][$stateValue] ?? 0);
        }

        $intakeOpen = $this->xmlIntake->isOpen($project);
        $collectionSettled = ! $intakeOpen && $queue === 0;

        $decisionPending = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where(function ($query) {
                $query->whereNull('decision')
                    ->orWhere('decision', ActivationProposalDecision::Pending);
            })
            ->count();

        $acceptedNotCommitted = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('decision', ActivationProposalDecision::Accepted)
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $reviewStatus = $project->fiscal_review_status
            ?? ActivationFiscalReviewStatus::tryFrom((string) ($gate['review_status'] ?? 'pending'))
            ?? ActivationFiscalReviewStatus::Pending;

        $steps = [
            [
                'id' => 'collect',
                'label' => '1. Coleta',
                'description' => 'Envie os XML e aguarde o processamento automático.',
                'tab' => 'files',
                'status' => 'upcoming',
            ],
            [
                'id' => 'diagnostico',
                'label' => '2. Diagnóstico',
                'description' => 'Leitura fiscal do XML, com correção das propostas antes da confirmação.',
                'tab' => 'diagnostics',
                'status' => 'upcoming',
            ],
            [
                'id' => 'propostas',
                'label' => '3. Propostas',
                'description' => 'Aceite ou rejeite filiais, parceiros, produtos e tributação.',
                'tab' => 'proposals',
                'status' => 'upcoming',
            ],
            [
                'id' => 'confirmacao',
                'label' => '4. Confirmação',
                'description' => 'Confira o resumo e confirme a importação no ERP.',
                'tab' => 'confirmation',
                'status' => 'upcoming',
            ],
            [
                'id' => 'historico',
                'label' => '5. Histórico',
                'description' => 'Decisões, commits e falhas do lote.',
                'tab' => 'history',
                'status' => 'upcoming',
            ],
            [
                'id' => 'resultado',
                'label' => '6. Resultado',
                'description' => 'Checklist de prontidão pós-importação.',
                'tab' => 'readiness',
                'status' => 'upcoming',
            ],
        ];

        $currentStep = 'collect';

        $diagnosisOpen = in_array($reviewStatus, [
            ActivationFiscalReviewStatus::Scheduled,
            ActivationFiscalReviewStatus::Running,
            ActivationFiscalReviewStatus::Failed,
            ActivationFiscalReviewStatus::AwaitingCadastros,
        ], true);

        if ($project->import_committed_at !== null) {
            $currentStep = 'resultado';
        } elseif ($this->importRecovery->hasIncompleteImport($project)) {
            $currentStep = 'confirmacao';
        } elseif (! $collectionSettled || $reviewStatus === ActivationFiscalReviewStatus::Pending) {
            $currentStep = 'collect';
        } elseif ($diagnosisOpen) {
            $currentStep = 'diagnostico';
        } elseif ($decisionPending > 0) {
            $currentStep = 'propostas';
        } elseif ($acceptedNotCommitted > 0) {
            $currentStep = 'confirmacao';
        } elseif ($project->implantation_phase?->value === ActivationImplantationPhase::Imported->value) {
            $currentStep = 'historico';
        } elseif ($processed > 0) {
            $currentStep = 'diagnostico';
        }

        $readOnly = $project->import_committed_at !== null;
        $pendingErrors = $this->fileDismissal->pendingErrorCount((string) $project->id);

        foreach ($steps as &$step) {
            if ($step['id'] === $currentStep) {
                $step['status'] = 'current';
            } elseif (ActivationJourneySteps::indexOf($step['id']) < ActivationJourneySteps::indexOf($currentStep)) {
                $step['status'] = 'done';
            }
        }
        unset($step);

        $hint = null;

        if ($currentStep === 'diagnostico') {
            $hint = 'O diagnóstico já corrige NCM e grupos tributários a partir do XML. Na etapa 3 você só confirma o que importar.';
        } elseif ($currentStep === 'propostas' && $decisionPending > 0) {
            $hint = 'Filiais já cadastradas pelo CNPJ foram aceitas automaticamente. Revise o restante e use aceite em massa quando fizer sentido.';
        } elseif ($currentStep === 'confirmacao') {
            $hint = 'Após confirmar, os cadastros serão gravados no ERP. Estoque não é movimentado nesta importação.';
        } elseif ($currentStep === 'collect' && $intakeOpen) {
            $hint = 'O envio continua em lotes. O diagnóstico só começa depois que todos os XML forem recebidos e processados.';
        } elseif ($currentStep === 'collect' && $queue > 0) {
            $hint = "Aguardando o processamento de {$queue} arquivo(s). O avanço libera quando a fila terminar.";
        } elseif ($currentStep === 'collect' && $collectionSettled && $processed > 0 && $pendingErrors === 0) {
            $hint = 'Todos os XML foram recebidos e processados. Avance para iniciar o diagnóstico.';
        }

        if ($pendingErrors > 0 && $currentStep === 'collect') {
            $hint = ($hint ? $hint.' ' : '')."{$pendingErrors} arquivo(s) com erro — ignore para seguir ou reprocesse.";
        }

        $phase = $this->phaseService->deriveForProject($project, $currentStep);
        $nav = $this->buildNav(
            $project,
            $currentStep,
            $readOnly,
            $queue,
            $pendingErrors,
            $processed,
            $reviewStatus,
            $decisionPending,
            $intakeOpen,
        );

        return [
            'current_step' => $currentStep,
            'hint' => $hint,
            'implantation_phase' => $phase->value,
            'read_only' => $readOnly,
            'nav' => $nav,
            'steps' => $steps,
        ];
    }

    /**
     * @return array{step_index: int, can_go_prev: bool, can_go_next: bool, next_blockers: list<string>, prev_step: string|null, next_step: string|null}
     */
    private function buildNav(
        ActivationProject $project,
        string $currentStep,
        bool $readOnly,
        int $queue,
        int $pendingErrors,
        int $processed,
        ActivationFiscalReviewStatus $reviewStatus,
        int $decisionPending,
        bool $intakeOpen,
    ): array {
        $stepIndex = ActivationJourneySteps::indexOf($currentStep);
        $prevStep = ActivationJourneySteps::adjacent($currentStep, -1);
        $nextStep = ActivationJourneySteps::adjacent($currentStep, 1);
        $blockers = [];

        if ($nextStep !== null && ! $readOnly) {
            $blockers = $this->blockersForTransition($currentStep, $nextStep, $queue, $pendingErrors, $processed, $reviewStatus, $decisionPending, $intakeOpen);
        }

        return [
            'step_index' => $stepIndex,
            'can_go_prev' => $prevStep !== null,
            'can_go_next' => $nextStep !== null && ($readOnly || $blockers === []),
            'next_blockers' => $blockers,
            'prev_step' => $prevStep,
            'next_step' => $nextStep,
        ];
    }

    /**
     * @return list<string>
     */
    private function blockersForTransition(
        string $from,
        string $to,
        int $queue,
        int $pendingErrors,
        int $processed,
        ActivationFiscalReviewStatus $reviewStatus,
        int $decisionPending,
        bool $intakeOpen,
    ): array {
        $blockers = [];

        if ($from === 'collect' && $to === 'diagnostico') {
            if ($intakeOpen) {
                $blockers[] = 'O envio dos XML ainda não terminou.';
            }

            if ($queue > 0) {
                $blockers[] = 'Aguarde o processamento de todos os XML.';
            }

            if ($pendingErrors > 0) {
                $blockers[] = 'Ignore ou corrija os arquivos com erro antes de seguir.';
            }

            if ($processed === 0) {
                $blockers[] = 'Envie pelo menos um XML processado com sucesso.';
            }
        }

        if ($from === 'diagnostico' && $to === 'propostas') {
            if ($reviewStatus === ActivationFiscalReviewStatus::Pending) {
                $blockers[] = 'Inicie ou aguarde o diagnóstico fiscal.';
            } elseif ($reviewStatus === ActivationFiscalReviewStatus::Failed) {
                $blockers[] = 'Diagnóstico fiscal falhou. Reprocesse na aba Diagnóstico.';
            } elseif ($reviewStatus === ActivationFiscalReviewStatus::Running || $reviewStatus === ActivationFiscalReviewStatus::Scheduled) {
                $blockers[] = 'Diagnóstico fiscal em execução — aguarde a conclusão.';
            }
        }

        if ($from === 'propostas' && $to === 'confirmacao' && $decisionPending > 0) {
            $blockers[] = 'Ainda há propostas sem decisão (aceitar/rejeitar).';
        }

        return $blockers;
    }
}
