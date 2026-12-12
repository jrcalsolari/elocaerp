<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ActivationImportCommitTaskService
{
    public const TYPE = 'import_commit';

    public function isRunning(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        return is_array($task)
            && ($task['type'] ?? '') === self::TYPE
            && ($task['status'] ?? '') === 'running';
    }

    public function assertNotRunning(ActivationProject $project): void
    {
        $this->reconcileIfStale($project);
        $project->refresh();

        if ($this->isRunning($project)) {
            throw new InvalidArgumentException(
                'Importação em andamento — aguarde concluir antes de iniciar outra operação.',
            );
        }

        if (app(ActivationProposalBulkTaskService::class)->isRunning($project)) {
            throw new InvalidArgumentException(
                'Aceite em massa em andamento — aguarde concluir antes de confirmar a importação.',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function start(ActivationProject $project, int $total): array
    {
        $task = [
            'id' => (string) Str::uuid(),
            'type' => self::TYPE,
            'status' => 'running',
            'label' => 'Confirmando importação',
            'phase' => 'cadastro',
            'done' => 0,
            'total' => max(1, $total),
            'percent' => 0,
            'updated_at' => now()->toIso8601String(),
        ];

        $project->update(['long_running_task' => $task]);

        return $task;
    }

    /**
     * @param  array<string, mixed>|null  $task
     * @return array<string, mixed>
     */
    public function advance(
        ActivationProject $project,
        ?array $task,
        int $processedInChunk,
        int $remaining,
        int $committedInChunk = 0,
    ): array {
        $base = is_array($task) ? $task : ($project->long_running_task ?? []);
        $done = min((int) ($base['total'] ?? 0), (int) ($base['done'] ?? 0) + max(0, $processedInChunk));
        $total = max(1, (int) ($base['total'] ?? 1));
        $committedTotal = (int) ($base['committed_total'] ?? 0) + max(0, $committedInChunk);

        $next = [
            ...$base,
            'type' => self::TYPE,
            'status' => $remaining > 0 ? 'running' : 'completed',
            'done' => $done,
            'total' => $total,
            'committed_total' => $committedTotal,
            'percent' => (int) round(($done / $total) * 100),
            'phase' => $remaining > 0 ? 'cadastro' : 'done',
            'updated_at' => now()->toIso8601String(),
        ];

        if ($remaining <= 0) {
            $next['label'] = 'Importação concluída';
            $next['percent'] = 100;
        }

        $project->update(['long_running_task' => $next]);

        return $next;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function complete(ActivationProject $project, array $result): array
    {
        $base = is_array($project->long_running_task) ? $project->long_running_task : [];
        $next = [
            ...$base,
            'type' => self::TYPE,
            'status' => 'completed',
            'label' => 'Importação concluída',
            'phase' => 'done',
            'done' => (int) ($base['total'] ?? 1),
            'total' => (int) ($base['total'] ?? 1),
            'percent' => 100,
            'result' => $result,
            'updated_at' => now()->toIso8601String(),
        ];

        $project->update(['long_running_task' => $next]);

        return $next;
    }

    /**
     * @return array<string, mixed>
     */
    public function fail(ActivationProject $project, string $message): array
    {
        $task = is_array($project->long_running_task) ? $project->long_running_task : [];
        $next = [
            ...$task,
            'type' => self::TYPE,
            'status' => 'failed',
            'phase' => 'failed',
            'label' => 'Falha na importação',
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
        ];

        $project->update(['long_running_task' => $next]);

        return $next;
    }

    public function failWithRecovery(ActivationProject $project, string $message): array
    {
        $task = $this->fail($project, $message);
        app(ActivationImportFailureRecoveryService::class)->afterImportJobFailed($project->fresh());

        return $task;
    }

    public function reconcileIfStale(ActivationProject $project): bool
    {
        $recovery = app(ActivationImportFailureRecoveryService::class);

        if (! $recovery->isImportTaskStale($project)) {
            return false;
        }

        $this->failWithRecovery(
            $project,
            'A importação foi interrompida (tempo esgotado). Você pode tentar novamente ou voltar às propostas.',
        );

        return true;
    }

    public function dismiss(ActivationProject $project): void
    {
        $task = $project->long_running_task;

        if (! is_array($task) || ($task['type'] ?? '') !== self::TYPE) {
            throw new InvalidArgumentException('Nenhuma confirmação de importação ativa para dispensar.');
        }

        $status = (string) ($task['status'] ?? '');

        if ($status === 'running') {
            $this->reconcileIfStale($project);
            $project->refresh();

            if ($this->isRunning($project)) {
                throw new InvalidArgumentException('Importação ainda em andamento — aguarde ou espere o tempo de segurança.');
            }

            $task = $project->long_running_task ?? $task;
            $status = (string) ($task['status'] ?? '');
        }

        if (! in_array($status, ['failed', 'completed'], true)) {
            throw new InvalidArgumentException('Só é possível dispensar após conclusão ou falha da importação.');
        }

        $project->update(['long_running_task' => null]);
    }
}
