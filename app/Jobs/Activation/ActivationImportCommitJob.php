<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Tenant;
use App\Services\Activation\ActivationImportCommitService;
use App\Services\Activation\ActivationImportCommitTaskService;
use App\Services\Activation\ActivationImportFailureRecoveryService;
use App\Services\Activation\ActivationLongRunningTaskCoordinator;
use App\Services\Activation\ActivationProjectProgressBroadcaster;
use App\Support\Activation\ActivationPublicError;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ActivationImportCommitJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout;

    public function __construct(
        public string $tenantId,
        public string $projectId,
    ) {
        $this->timeout = (int) config('activation.import_commit.job_timeout_seconds', 300);
    }

    public function handle(
        ActivationImportCommitService $commit,
        ActivationProjectProgressBroadcaster $progress,
        ActivationImportCommitTaskService $importTask,
        ActivationLongRunningTaskCoordinator $taskCoordinator,
        ActivationImportFailureRecoveryService $failureRecovery,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        $tenant->run(function () use ($commit, $progress, $importTask, $taskCoordinator, $failureRecovery): void {
            $project = ActivationProject::query()->find($this->projectId);

            if ($project === null) {
                return;
            }

            $taskCoordinator->reconcile($project);
            $project->refresh();

            if (! $importTask->isRunning($project)) {
                Log::warning('activation.import_commit.skipped', [
                    'project_id' => $this->projectId,
                    'reason' => 'Nenhuma tarefa import_commit em execução.',
                ]);

                return;
            }

            $chunkSize = max(1, (int) config('activation.import_commit.chunk_size', 50));
            $accumulatedErrors = [];

            if (is_array($project->long_running_task)) {
                $accumulatedErrors = $project->long_running_task['errors'] ?? [];
                if (! is_array($accumulatedErrors)) {
                    $accumulatedErrors = [];
                }
            }

            try {
                $chunk = $commit->commitChunk($project->fresh(), $chunkSize);
                $processed = $chunk['committed'] + $chunk['failed'];
                $remaining = (int) $chunk['remaining'];

                if ($remaining > 0 && $processed === 0) {
                    $importTask->failWithRecovery(
                        $project->refresh(),
                        'Nenhuma proposta foi gravada neste lote — importação interrompida.',
                    );
                    $progress->dispatch($this->projectId, null, 'import_commit_failed');

                    return;
                }

                $accumulatedErrors = [...$accumulatedErrors, ...$chunk['errors']];

                $project->refresh();
                $task = $importTask->advance(
                    $project,
                    $project->long_running_task,
                    $processed,
                    $remaining,
                    $chunk['committed'],
                );

                if ($remaining > 0) {
                    $project->update([
                        'long_running_task' => [
                            ...$task,
                            'errors' => array_slice($accumulatedErrors, 0, 50),
                        ],
                    ]);

                    $progress->dispatch($this->projectId, null, 'import_commit_progress');

                    self::dispatch($this->tenantId, $this->projectId);

                    return;
                }

                $hasCommitFailures = ActivationProposal::query()
                    ->where('activation_project_id', $project->id)
                    ->where('status', ActivationProposalStatus::Pending)
                    ->where('decision', ActivationProposalDecision::CommitFailed)
                    ->exists();

                if ($hasCommitFailures || $accumulatedErrors !== []) {
                    $importTask->failWithRecovery(
                        $project->refresh(),
                        'Parte das propostas não foi gravada. Corrija os erros e confirme a importação novamente.',
                    );
                    $failureRecovery->afterImportJobFailed($project->refresh());
                    $progress->dispatch($this->projectId, null, 'import_commit_failed');

                    return;
                }

                $commit->finalizeImport($project->fresh());
                $importTask->complete($project->refresh(), [
                    'committed' => (int) ($task['committed_total'] ?? 0),
                    'failed' => count($accumulatedErrors),
                    'errors' => array_slice($accumulatedErrors, 0, 50),
                ]);

                $progress->dispatch($this->projectId, null, 'import_commit_completed');
            } catch (InvalidArgumentException $exception) {
                $importTask->failWithRecovery($project->refresh(), $exception->getMessage());
                $progress->dispatch($this->projectId, null, 'import_commit_failed');

                Log::warning('activation.import_commit.failed', [
                    'project_id' => $this->projectId,
                    'message' => $exception->getMessage(),
                ]);
            } catch (Throwable $exception) {
                $importTask->failWithRecovery($project->refresh(), ActivationPublicError::message($exception));
                $progress->dispatch($this->projectId, null, 'import_commit_failed');

                Log::error('activation.import_commit.error', [
                    'project_id' => $this->projectId,
                    'message' => $exception->getMessage(),
                ]);

                throw $exception;
            }
        });
    }
}
