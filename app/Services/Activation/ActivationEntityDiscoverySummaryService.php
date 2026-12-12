<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Support\Activation\ActivationProcessedFileStates;

final class ActivationEntityDiscoverySummaryService
{
    /**
     * @return array<string, mixed>
     */
    public function forProject(ActivationProject $project): array
    {
        $projectId = (string) $project->id;

        $byState = [];
        $stateCounts = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->selectRaw('state, COUNT(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');

        foreach (ActivationFileState::cases() as $state) {
            $byState[$state->value] = (int) ($stateCounts[$state->value] ?? 0);
        }

        $total = array_sum($byState);
        $success = 0;

        foreach (ActivationProcessedFileStates::successStateValues() as $value) {
            $success += (int) ($byState[$value] ?? 0);
        }

        $errors = (int) ($byState[ActivationFileState::Error->value] ?? 0);
        $skipped = (int) ($byState[ActivationFileState::Skipped->value] ?? 0);

        $entityCards = [];

        foreach ($this->catalogKinds() as $kind) {
            $entityCards[] = $this->entityCard($projectId, $kind);
        }

        $entityCards[] = [
            'key' => 'auxiliares',
            'label' => 'Auxiliares ignorados',
            'discovered' => $skipped,
            'pending_decision' => 0,
            'accepted' => 0,
            'rejected' => 0,
            'committed' => 0,
            'errors' => 0,
        ];

        return [
            'files' => [
                'total' => $total,
                'processed' => $success + $skipped,
                'success' => $success,
                'error' => $errors,
                'skipped' => $skipped,
                'in_progress' => max(0, $total - $success - $errors - $skipped),
            ],
            'entities' => $entityCards,
        ];
    }

    /**
     * @return list<ActivationProposalKind>
     */
    private function catalogKinds(): array
    {
        return [
            ActivationProposalKind::Branch,
            ActivationProposalKind::Warehouse,
            ActivationProposalKind::Partner,
            ActivationProposalKind::Product,
            ActivationProposalKind::OperationNature,
            ActivationProposalKind::TaxGroupCreate,
            ActivationProposalKind::TaxGroupRules,
            ActivationProposalKind::ProductTaxGroup,
            ActivationProposalKind::FinancialTitle,
            ActivationProposalKind::CommercialDocument,
            ActivationProposalKind::PaymentMethod,
            ActivationProposalKind::ProductSupplier,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function entityCard(string $projectId, ActivationProposalKind $kind): array
    {
        $base = ActivationProposal::query()->where('activation_project_id', $projectId)->where('kind', $kind);

        return [
            'key' => $kind->value,
            'label' => $kind->label(),
            'discovered' => (clone $base)->count(),
            'pending_decision' => (clone $base)
                ->where('status', ActivationProposalStatus::Pending)
                ->where(function ($q) {
                    $q->whereNull('decision')->orWhere('decision', ActivationProposalDecision::Pending);
                })
                ->count(),
            'accepted' => (clone $base)->where('decision', ActivationProposalDecision::Accepted)->count(),
            'rejected' => (clone $base)->where('decision', ActivationProposalDecision::Rejected)->count(),
            'committed' => (clone $base)->where('decision', ActivationProposalDecision::Committed)->count(),
            'errors' => (clone $base)->where('decision', ActivationProposalDecision::CommitFailed)->count(),
        ];
    }
}
