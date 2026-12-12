<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Events\Realtime\ActivationProjectProgressUpdated;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationFileListPresenter;
use Illuminate\Support\Facades\Broadcast;

final class ActivationProjectProgressBroadcaster
{
    public function __construct(
        private readonly ActivationProjectIndexService $projectIndex,
    ) {}

    public function dispatch(
        string $projectId,
        ?ActivationFile $file = null,
        string $reason = 'updated',
    ): void {
        if (Broadcast::getDefaultDriver() === 'null') {
            return;
        }

        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '') {
            return;
        }

        $project = ActivationProject::query()->find($projectId);

        if ($project === null) {
            return;
        }

        $stateCounts = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->selectRaw('state, COUNT(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');

        $byState = [];

        foreach (ActivationFileState::cases() as $state) {
            $byState[$state->value] = (int) ($stateCounts[$state->value] ?? 0);
        }

        $processingQueueCount = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->whereIn('state', [
                ActivationFileState::Received,
                ActivationFileState::Interpreted,
                ActivationFileState::Validated,
            ])
            ->count();

        $payload = [
            'activation_project_id' => $projectId,
            'reason' => $reason,
            'files_by_state' => $byState,
            'files_total' => array_sum($byState),
            'processing_queue_count' => $processingQueueCount,
            'fiscal_review_status' => $project->fiscal_review_status?->value,
            'long_running_task' => $project->long_running_task,
            'implantation_phase' => $project->implantation_phase?->value,
        ];

        if ($file !== null) {
            $file->refresh();
            $payload['file'] = ActivationFileListPresenter::row($file);
        }

        if (str_starts_with($reason, 'bulk_approve')) {
            $pendingByKind = $this->projectIndex->pendingProposalsByKind($projectId);
            $payload['proposals_pending_by_kind'] = $pendingByKind;
            $payload['pending_proposals_count'] = array_sum($pendingByKind);
        }

        if (str_starts_with($reason, 'import_commit')) {
            $payload['import_committed_at'] = $project->import_committed_at?->toIso8601String();
            $payload['selectedProject'] = [
                'import_committed_at' => $project->import_committed_at?->toIso8601String(),
                'is_imported' => $project->import_committed_at !== null,
                'implantation_phase' => $project->implantation_phase?->value,
                'pending_proposals_count' => $this->projectIndex->projectCounts($project)['pending_proposals_count'],
            ];
        }

        if ($reason === 'import_commit_completed') {
            $payload['journey'] = app(ActivationImplantationJourneyService::class)->forProject($project);
        }

        ActivationProjectProgressUpdated::dispatch($tenantId, $projectId, $payload);
    }
}
