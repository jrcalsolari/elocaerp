<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;
use App\Support\Storage\UserFileStorage;
use InvalidArgumentException;
use ZipArchive;

final class ActivationArchiveIngestService
{
    private const MAX_XML_FILES = 5000;

    private const MAX_UNCOMPRESSED_BYTES = 1_073_741_824;

    public function __construct(
        private readonly ActivationFilePipelineService $pipeline,
    ) {}

    public function ingestZipArchive(ActivationProject $project, string $archiveStoragePath): int
    {
        $contents = UserFileStorage::get($archiveStoragePath);

        if ($contents === null || $contents === '') {
            throw new InvalidArgumentException('Arquivo compactado não encontrado.');
        }

        $absolutePath = tempnam(sys_get_temp_dir(), 'activation-zip-');

        if ($absolutePath === false) {
            throw new InvalidArgumentException('Não foi possível abrir o arquivo ZIP.');
        }

        file_put_contents($absolutePath, $contents);

        $zip = new ZipArchive;
        $opened = $zip->open($absolutePath);

        if ($opened !== true) {
            @unlink($absolutePath);

            throw new InvalidArgumentException('Não foi possível abrir o arquivo ZIP.');
        }

        $queued = 0;
        $xmlCandidates = 0;
        $uncompressedTotal = 0;

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entryName = $zip->getNameIndex($index);

                if (! is_string($entryName) || str_ends_with($entryName, '/')) {
                    continue;
                }

                if (! $this->isXmlEntry($entryName)) {
                    continue;
                }

                $xmlCandidates++;

                if ($xmlCandidates > self::MAX_XML_FILES) {
                    throw new InvalidArgumentException('O ZIP contém mais XML do que o limite permitido.');
                }

                $stat = $zip->statIndex($index);
                $uncompressedSize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
                $uncompressedTotal += $uncompressedSize;

                if ($uncompressedTotal > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new InvalidArgumentException('O ZIP excede o tamanho descomprimido permitido.');
                }
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entryName = $zip->getNameIndex($index);

                if (! is_string($entryName) || str_ends_with($entryName, '/') || ! $this->isXmlEntry($entryName)) {
                    continue;
                }

                $contents = $zip->getFromIndex($index);

                if ($contents === false || $contents === '') {
                    continue;
                }

                $baseName = basename(str_replace('\\', '/', $entryName));
                $this->pipeline->receiveFromContents($project, $baseName, $contents);
                $queued++;
            }
        } finally {
            $zip->close();
            @unlink($absolutePath);
        }

        return $queued;
    }

    private function isXmlEntry(string $entryName): bool
    {
        $normalized = strtolower(str_replace('\\', '/', $entryName));

        return str_ends_with($normalized, '.xml');
    }
}
