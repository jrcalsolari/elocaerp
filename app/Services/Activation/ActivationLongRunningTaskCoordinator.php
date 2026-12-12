<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;
use Illuminate\Support\Carbon;

/**
 * Evita tarefas órfãs no long_running_task (job interrompido, formato legado) e libera a jornada.
 */
final class ActivationLongRunningTaskCoordinator
{
    public function reconcile(ActivationProject $project): bool
    {
        $changed = false;

        if ($this->reconcileImportCommit($project)) {
            $changed = true;
        }

        return $changed;
    }

    private function reconcileImportCommit(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        if (! is_array($task) || ($task['status'] ?? '') !== 'running') {
            return false;
        }

        $importTask = app(ActivationImportCommitTaskService::class);
        $type = (string) ($task['type'] ?? '');

        if ($type === ActivationImportCommitTaskService::TYPE) {
            if ($importTask->reconcileIfStale($project)) {
                $project->refresh();

                return true;
            }

            return false;
        }

        $label = (string) ($task['label'] ?? '');

        if ($label === 'Confirmando importação' || $type === '') {
            $importTask->failWithRecovery(
                $project,
                'A importação anterior ficou trav na fila. Você pode tentar novamente ou voltar às propostas.',
            );
            $project->refresh();

            return true;
        }

        $updatedAt = $task['updated_at'] ?? null;

        if (! is_string($updatedAt) || $updatedAt === '') {
            $project->update(['long_running_task' => null]);
            $project->refresh();

            return true;
        }

        $timeout = max(120, (int) config('activation.import_commit.job_timeout_seconds', 300));

        if (Carbon::parse($updatedAt)->addSeconds($timeout)->isPast()) {
            $importTask->failWithRecovery(
                $project,
                'Tarefa longa interrompida — liberado para continuar.',
            );
            $project->refresh();

            return true;
        }

        return false;
    }
}
