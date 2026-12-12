<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\Ncm;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationProcessedFileStates;

final class ActivationNcmBatchValidationService
{
    /**
     * @return list<array{code: string, occurrences: int, sample_descriptions: list<string>, missing_in_catalog: bool, file_ids: list<string>}>
     */
    public function collectForProject(ActivationProject $project): array
    {
        $buckets = [];

        ActivationFileChunkWalker::forProject(
            (string) $project->id,
            ActivationProcessedFileStates::successStateValues(),
            100,
            ['normalized'],
            function (ActivationFile $file) use (&$buckets) {
                $normalized = $file->normalized;

                if (! is_array($normalized)) {
                    return;
                }

                foreach ($normalized['items'] ?? [] as $item) {
                    $code = Ncm::normalizeCode((string) ($item['ncm'] ?? ''));

                    if ($code === null) {
                        continue;
                    }

                    if (! isset($buckets[$code])) {
                        $buckets[$code] = [
                            'code' => $code,
                            'occurrences' => 0,
                            'sample_descriptions' => [],
                            'file_ids' => [],
                        ];
                    }

                    $buckets[$code]['occurrences']++;
                    $desc = trim((string) ($item['description'] ?? ''));

                    if ($desc !== '' && count($buckets[$code]['sample_descriptions']) < 3) {
                        $buckets[$code]['sample_descriptions'][] = $desc;
                    }

                    $fileId = (string) $file->id;

                    if (! in_array($fileId, $buckets[$code]['file_ids'], true)) {
                        $buckets[$code]['file_ids'][] = $fileId;
                    }
                }
            },
        );

        $out = [];

        foreach ($buckets as $row) {
            $exists = Ncm::query()->where('code', $row['code'])->exists();
            $row['missing_in_catalog'] = ! $exists;
            $out[] = $row;
        }

        usort($out, fn (array $a, array $b): int => $b['occurrences'] <=> $a['occurrences']);

        return $out;
    }
}
