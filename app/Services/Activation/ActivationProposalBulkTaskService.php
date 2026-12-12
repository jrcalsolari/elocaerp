<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ActivationProposalBulkTaskService
{
    public const TYPE = 'bulk_approve_proposals';

    public function isRunning(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        return is_array($task)
            && ($task['type'] ?? '') === self::TYPE
            && ($task['status'] ?? '') === 'running';
    }

    public function assertNotRunning(ActivationProject $project): void
    {
        if ($this->isRunning($project)) {
            throw new InvalidArgumentException(
                'Aceite em massa em andamento — aguarde concluir antes de decidir propostas individualmente.',
            );
        }

        if (app(ActivationImportCommitTaskService::class)->isRunning($project)) {
            throw new InvalidArgumentException(
                'Importação em andamento — aguarde concluir antes de decidir propostas em massa.',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function start(ActivationProject $project, int $total, ?string $kindLabel): array
    {
        $task = [
            'id' => (string) Str::uuid(),
            'type' => self::TYPE,
            'status' => 'running',
            'label' => $kindLabel !== null && $kindLabel !== ''
                ? "Aceitando {$kindLabel}"
                : 'Aceitando propostas em massa',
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
    public function advance(ActivationProject $project, ?array $task, int $processedInChunk, int $remaining): array
    {
        $base = is_array($task) ? $task : ($project->long_running_task ?? []);
        $done = min((int) ($base['total'] ?? 0), (int) ($base['done'] ?? 0) + max(0, $processedInChunk));
        $total = max(1, (int) ($base['total'] ?? 1));

        $next = [
            ...$base,
            'type' => self::TYPE,
            'status' => $remaining > 0 ? 'running' : 'completed',
            'done' => $done,
            'total' => $total,
            'percent' => (int) round(($done / $total) * 100),
            'updated_at' => now()->toIso8601String(),
        ];

        if ($remaining <= 0) {
            $next['label'] = 'Aceite em massa concluído';
            $next['percent'] = 100;
        }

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
            'label' => 'Falha no aceite em massa',
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
        ];

        $project->update(['long_running_task' => $next]);

        return $next;
    }
}
