<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProposal;
use InvalidArgumentException;

final class ActivationProposalDecisionService
{
    public function accept(ActivationProposal $proposal): ActivationProposal
    {
        if ($proposal->status !== ActivationProposalStatus::Pending) {
            throw new InvalidArgumentException('Proposta não está pendente.');
        }

        $proposal->update(['decision' => ActivationProposalDecision::Accepted]);

        return $proposal->fresh();
    }

    public function reject(ActivationProposal $proposal): ActivationProposal
    {
        if ($proposal->status !== ActivationProposalStatus::Pending) {
            throw new InvalidArgumentException('Proposta não está pendente.');
        }

        $proposal->update([
            'decision' => ActivationProposalDecision::Rejected,
            'status' => ActivationProposalStatus::Rejected,
        ]);

        return $proposal->fresh();
    }

    public function acceptPending(string $projectId, ?ActivationProposalKind $kind = null): int
    {
        $query = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('status', ActivationProposalStatus::Pending)
            ->where(function ($builder) {
                $builder->whereNull('decision')
                    ->orWhere('decision', ActivationProposalDecision::Pending);
            });

        if ($kind !== null) {
            $query->where('kind', $kind);
        }

        $count = 0;

        foreach ($query->orderBy('created_at')->get() as $proposal) {
            $this->accept($proposal);
            $count++;
        }

        return $count;
    }
}
