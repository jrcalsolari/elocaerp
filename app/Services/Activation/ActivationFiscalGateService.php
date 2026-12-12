<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;

final class ActivationFiscalGateService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(ActivationProject $project): array
    {
        $status = $this->resolveReviewStatus($project);
        $pendingFiscalConfig = $this->pendingFiscalConfigCount($project);
        $draftStructural = $this->draftStructuralCount($project);
        $effectedFiles = ActivationFile::query()
            ->where('activation_project_id', $project->id)
            ->where('state', ActivationFileState::Effected)
            ->count();

        $taxReviewSatisfied = in_array($status, [
            ActivationFiscalReviewStatus::Completed,
            ActivationFiscalReviewStatus::Waived,
        ], true);

        $hasStructuralProposals = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->whereIn('kind', $this->cadastroKinds())
            ->exists();

        $requiresFiscalReview = $effectedFiles > 0 || $hasStructuralProposals || $draftStructural > 0;

        $canApproveFiscalConfig = true;
        $canApproveCadastros = $draftStructural === 0;
        $canApproveImportWave = $taxReviewSatisfied && $pendingFiscalConfig === 0;
        $blockReason = null;

        if ($requiresFiscalReview && $status === ActivationFiscalReviewStatus::Pending) {
            $blockReason = 'Aguarde a leitura fiscal do XML ou execute “Reexecutar análise” no Diagnóstico.';
        } elseif ($status === ActivationFiscalReviewStatus::AwaitingCadastros) {
            $blockReason = 'Reprocesse o diagnóstico. Ele lê o XML, corrige as propostas e só então libera a confirmação.';
        } elseif ($pendingFiscalConfig > 0) {
            $blockReason = "Há {$pendingFiscalConfig} ajuste(s) tributário(s) pendente(s). Resolva em Propostas antes de aprovar documentos comerciais.";
        } elseif (! $canApproveImportWave && $effectedFiles > 0) {
            $blockReason = 'Conclua ou dispense a revisão tributária antes de aprovar histórico comercial e títulos.';
        } elseif ($draftStructural > 0) {
            $blockReason = 'Propostas de cadastro ainda aguardam liberação (estado draft).';
        }

        return [
            'review_status' => $status->value,
            'review_status_label' => $status->label(),
            'pending_fiscal_config' => $pendingFiscalConfig,
            'draft_structural_proposals' => $draftStructural,
            'effected_files' => $effectedFiles,
            'can_approve_fiscal_config' => $canApproveFiscalConfig,
            'can_approve_structural' => $canApproveCadastros,
            'can_approve_import_wave' => $canApproveImportWave,
            'block_reason' => $blockReason,
            'fiscal_review_completed_at' => $project->fiscal_review_completed_at?->toIso8601String(),
            'fiscal_review_waived_at' => $project->fiscal_review_waived_at?->toIso8601String(),
        ];
    }

    public function assertCanApproveCadastros(ActivationProject $project): void
    {
        if ($this->draftStructuralCount($project) > 0) {
            throw new \InvalidArgumentException('Propostas de cadastro ainda não estão liberadas para aprovação.');
        }
    }

    public function assertCanApproveImportWave(ActivationProject $project): void
    {
        $summary = $this->summary($project);

        if (! ($summary['can_approve_import_wave'] ?? false)) {
            throw new \InvalidArgumentException($summary['block_reason'] ?? 'Aprovação do histórico comercial bloqueada.');
        }
    }

    /** @deprecated Use assertCanApproveCadastros or assertCanApproveImportWave */
    public function assertCanApproveStructural(ActivationProject $project): void
    {
        $this->assertCanApproveImportWave($project);
    }

    public function assertProposalReviewable(ActivationProposal $proposal): void
    {
        $proposal->refresh();

        if ($proposal->review_state === ActivationProposalReviewState::Draft) {
            throw new \InvalidArgumentException('Proposta ainda aguarda etapa anterior da implantação.');
        }

        if ($proposal->kind->requiresFullFiscalReviewBeforeApproval()) {
            $this->assertCanApproveImportWave($proposal->project()->firstOrFail());
        } elseif ($proposal->kind->requiresFiscalGateBeforeApproval()) {
            $this->assertCanApproveCadastros($proposal->project()->firstOrFail());
        }
    }

    public function pendingFiscalConfigCount(ActivationProject $project): int
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->whereIn('kind', [
                ActivationProposalKind::TaxGroupCreate,
                ActivationProposalKind::TaxGroupRules,
                ActivationProposalKind::ProductTaxGroup,
            ])
            ->count();
    }

    public function draftStructuralCount(ActivationProject $project): int
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('review_state', ActivationProposalReviewState::Draft)
            ->whereIn('kind', $this->cadastroKinds())
            ->count();
    }

    public function promoteStructuralDraftsToReady(ActivationProject $project): int
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('review_state', ActivationProposalReviewState::Draft)
            ->whereIn('kind', $this->cadastroKinds())
            ->update(['review_state' => ActivationProposalReviewState::Ready]);
    }

    public function promoteImportWaveDraftsToReady(ActivationProject $project): int
    {
        if (! ($this->summary($project)['can_approve_import_wave'] ?? false)) {
            return 0;
        }

        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('review_state', ActivationProposalReviewState::Draft)
            ->whereIn('kind', [
                ActivationProposalKind::CommercialDocument,
                ActivationProposalKind::FinancialTitle,
            ])
            ->update(['review_state' => ActivationProposalReviewState::Ready]);
    }

    private function resolveReviewStatus(ActivationProject $project): ActivationFiscalReviewStatus
    {
        $stored = $project->fiscal_review_status;

        if ($stored instanceof ActivationFiscalReviewStatus) {
            return $stored;
        }

        if (is_string($stored) && $stored !== '') {
            return ActivationFiscalReviewStatus::tryFrom($stored) ?? ActivationFiscalReviewStatus::Pending;
        }

        $reportStatus = $project->fiscal_analysis_report['status'] ?? null;

        return match ($reportStatus) {
            'completed' => ActivationFiscalReviewStatus::Completed,
            'awaiting_cadastros' => ActivationFiscalReviewStatus::AwaitingCadastros,
            default => ActivationFiscalReviewStatus::Pending,
        };
    }

    /**
     * @return list<ActivationProposalKind>
     */
    private function cadastroKinds(): array
    {
        return [
            ActivationProposalKind::Partner,
            ActivationProposalKind::Product,
            ActivationProposalKind::OperationNature,
        ];
    }
}
