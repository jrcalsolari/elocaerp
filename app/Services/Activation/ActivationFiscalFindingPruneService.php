<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;

final class ActivationFiscalFindingPruneService
{
    /**
     * Remove propostas de risco criadas a partir de pré-requisitos obsoletos (ex.: milhares de "produto não resolvido").
     */
    public function pruneObsoletePrerequisites(ActivationProject $project): int
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', ActivationProposalKind::FiscalFinding)
            ->where('status', ActivationProposalStatus::Pending)
            ->where(function ($query): void {
                $query->where('payload->code', 'prerequisite_product')
                    ->orWhere('payload->title', 'Produto não resolvido');
            })
            ->delete();
    }
}
