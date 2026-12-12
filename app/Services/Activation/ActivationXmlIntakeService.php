<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;

/**
 * Controla o envio em lotes. O diagnóstico não começa enquanto o último lote não chegou.
 */
final class ActivationXmlIntakeService
{
    public function markReceiving(ActivationProject $project, int $batchIndex, int $batchTotal, int $expectedFiles): void
    {
        $batchTotal = max(1, $batchTotal);
        $batchIndex = max(1, $batchIndex);

        $project->update([
            'long_running_task' => [
                'type' => 'xml_upload',
                'status' => 'running',
                'label' => 'Recebendo XML',
                'done' => $batchIndex,
                'total' => $batchTotal,
                'percent' => (int) round(($batchIndex / $batchTotal) * 100),
                'expected_files' => $expectedFiles,
                'complete' => false,
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function markComplete(ActivationProject $project, int $expectedFiles): void
    {
        $project->update([
            'long_running_task' => [
                'type' => 'xml_upload',
                'status' => 'completed',
                'label' => 'Envio recebido',
                'done' => $expectedFiles,
                'total' => max(1, $expectedFiles),
                'percent' => 100,
                'expected_files' => $expectedFiles,
                'complete' => true,
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function isOpen(ActivationProject $project): bool
    {
        $task = $project->long_running_task;

        return is_array($task)
            && ($task['type'] ?? '') === 'xml_upload'
            && ($task['complete'] ?? false) !== true;
    }
}
