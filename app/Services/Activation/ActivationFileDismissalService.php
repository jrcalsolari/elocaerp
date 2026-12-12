<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ActivationFileDismissalService
{
    public function dismiss(ActivationFile $file): ActivationFile
    {
        if ($file->state !== ActivationFileState::Error) {
            throw new InvalidArgumentException('Só é possível ignorar arquivos com erro de processamento.');
        }

        $classification = is_array($file->classification) ? $file->classification : [];

        $file->update([
            'state' => ActivationFileState::Skipped,
            'classification' => array_merge($classification, [
                'user_dismissed' => true,
                'dismissed_reason' => $file->error_message,
                'detected_kind' => $classification['detected_kind'] ?? null,
                'deferred' => true,
                'auxiliary' => false,
            ]),
            'error_message' => null,
        ]);

        return $file->fresh();
    }

    public function pendingErrorCount(string $projectId): int
    {
        return ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->where('state', ActivationFileState::Error)
            ->count();
    }

    public function dismissAllErrors(ActivationProject $project): int
    {
        $count = 0;

        DB::transaction(function () use ($project, &$count): void {
            ActivationFile::query()
                ->where('activation_project_id', $project->id)
                ->where('state', ActivationFileState::Error)
                ->orderBy('id')
                ->chunkById(100, function ($files) use (&$count): void {
                    foreach ($files as $file) {
                        $this->dismiss($file);
                        $count++;
                    }
                });
        });

        return $count;
    }
}
