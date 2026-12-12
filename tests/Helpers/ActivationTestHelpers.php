<?php

use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;

function satisfyActivationFiscalGate(ActivationProject $project, bool $clearFiscalConfigProposals = true): void
{
    if ($clearFiscalConfigProposals) {
        ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->whereIn('kind', [
                ActivationProposalKind::TaxGroupCreate,
                ActivationProposalKind::TaxGroupRules,
                ActivationProposalKind::ProductTaxGroup,
            ])
            ->update(['status' => ActivationProposalStatus::Rejected]);
    }

    ActivationProposal::query()
        ->where('activation_project_id', $project->id)
        ->whereIn('kind', [
            ActivationProposalKind::Partner,
            ActivationProposalKind::Product,
            ActivationProposalKind::OperationNature,
            ActivationProposalKind::FinancialTitle,
            ActivationProposalKind::CommercialDocument,
        ])
        ->update(['review_state' => ActivationProposalReviewState::Ready]);

    $project->update([
        'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
        'fiscal_review_completed_at' => now(),
    ]);
}
