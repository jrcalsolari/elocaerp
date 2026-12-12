<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Enums\ActivationProposalKind;
use App\Models\ActivationProject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationProjectProgressBroadcaster;
use App\Services\Activation\ActivationProposalBulkTaskService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ActivationBulkApproveProposalsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout;

    public function __construct(
        public string $tenantId,
        public string $activationProjectId,
        public string $userId,
        public ?string $kind = null,
    ) {
        $this->timeout = (int) config('activation.bulk_approve.job_timeout_seconds', 180);
    }

    public function handle(
        ActivationApprovalService $approval,
        ActivationProjectProgressBroadcaster $progress,
        ActivationProposalBulkTaskService $bulkTask,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        Auth::login($user);

        $project = ActivationProject::query()->find($this->activationProjectId);

        if ($project === null) {
            return;
        }

        if (! $bulkTask->isRunning($project)) {
            return;
        }

        $kind = $this->kind !== null ? ActivationProposalKind::tryFrom($this->kind) : null;
        $chunkSize = max(1, (int) config('activation.bulk_approve.chunk_size', 100));
        $defer = (bool) config('activation.defer_erp_commit', true);

        try {
            $processed = $defer
                ? $approval->acceptApprovablePendingChunk($this->activationProjectId, $kind, $chunkSize)
                : $approval->approvePendingChunk($this->activationProjectId, $kind, $chunkSize);

            $remaining = $defer
                ? $approval->countBulkAcceptApprovable($this->activationProjectId, $kind)
                : $approval->countApprovablePending($this->activationProjectId, $kind);

            $project->refresh();
            $bulkTask->advance($project, $project->long_running_task, $processed, $remaining);
            $progress->dispatch($this->activationProjectId, null, 'bulk_approve_progress');

            if ($remaining > 0) {
                if ($processed === 0) {
                    $bulkTask->fail(
                        $project->refresh(),
                        'Nenhuma proposta nova foi aceita neste lote — aceite em massa interrompido para evitar loop.',
                    );
                    $progress->dispatch($this->activationProjectId, null, 'bulk_approve_failed');

                    return;
                }

                self::dispatch(
                    $this->tenantId,
                    $this->activationProjectId,
                    $this->userId,
                    $this->kind,
                );

                return;
            }

            $progress->dispatch($this->activationProjectId, null, 'bulk_approve_completed');
        } catch (InvalidArgumentException $exception) {
            $bulkTask->fail($project->refresh(), $exception->getMessage());
            $progress->dispatch($this->activationProjectId, null, 'bulk_approve_failed');

            Log::warning('activation.bulk_approve.failed', [
                'project_id' => $this->activationProjectId,
                'kind' => $this->kind,
                'message' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            $bulkTask->fail($project->refresh(), $exception->getMessage());
            $progress->dispatch($this->activationProjectId, null, 'bulk_approve_failed');

            Log::error('activation.bulk_approve.error', [
                'project_id' => $this->activationProjectId,
                'kind' => $this->kind,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
