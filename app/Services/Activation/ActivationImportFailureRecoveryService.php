<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationImplantationPhase;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use Illuminate\Support\Carbon;

final class ActivationImportFailureRecoveryService
{
    public function __construct(
        private readonly ActivationImplantationPhaseService $phases,
    ) {}

    public function afterImportJobFailed(ActivationProject $project): void
    {
        if ($project->import_committed_at !== null) {
            return;
        }

        $this->reopenCommitFailedProposals($project);
        $this->phases->syncPhase($project->fresh(), ActivationImplantationPhase::Confirmation);
    }

    public function reopenCommitFailedProposals(ActivationProject $project): int
    {
        if ($project->import_committed_at !== null) {
            return 0;
        }

        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('decision', ActivationProposalDecision::CommitFailed)
            ->update(['decision' => ActivationProposalDecision::Accepted]);
    }

    public function hasIncompleteImport(ActivationProject $project): bool
    {
        if ($project->import_committed_at !== null) {
            return false;
        }

        if ($this->importTaskBlocksJourney($project)) {
            return true;
        }

        $accepted = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('decision', ActivationProposalDecision::Accepted)
            ->exists();

        if ($accepted) {
            return true;
        }

        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('decision', ActivationProposalDecision::CommitFailed)
            ->exists();
    }

    public function importTaskBlocksJourney(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        if (! is_array($task) || ($task['type'] ?? '') !== ActivationImportCommitTaskService::TYPE) {
            return false;
        }

        return in_array($task['status'] ?? '', ['running', 'failed'], true);
    }

    public function isImportTaskStale(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        if (! is_array($task)
            || ($task['type'] ?? '') !== ActivationImportCommitTaskService::TYPE
            || ($task['status'] ?? '') !== 'running') {
            return false;
        }

        $updatedAt = $task['updated_at'] ?? null;

        if (! is_string($updatedAt) || $updatedAt === '') {
            return true;
        }

        $timeout = (int) config('activation.import_commit.job_timeout_seconds', 300);
        $grace = max(60, (int) config('activation.import_commit.stale_grace_seconds', 120));

        return Carbon::parse($updatedAt)->addSeconds($timeout + $grace)->isPast();
    }
}
