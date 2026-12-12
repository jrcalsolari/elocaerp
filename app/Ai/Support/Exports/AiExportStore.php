<?php

namespace App\Ai\Support\Exports;

use App\Support\Export\TabularExportData;
use App\Support\Export\TabularFileWriter;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Arquivos gerados pela GIA (Excel, CSV, PDF) para download.
 *
 * Mesmo caminho das exportações grandes do ERP no Lambda: o arquivo vai para o bucket temporário
 * ({tenant}/outgoing/...) e o usuário recebe uma URL pré-assinada com validade curta.
 */
class AiExportStore
{
    public const FORMATS = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
        'pdf' => 'application/pdf',
    ];

    public function __construct(
        private readonly TabularFileWriter $writer,
        private readonly TemporaryObjectTransfer $transfer,
    ) {}

    /**
     * @return array{url: string, filename: string, format: string, rows: int, bytes: int, expires_at: string}
     */
    public function store(TabularExportData $data, string $format): array
    {
        $filename = (Str::slug(Str::limit($data->title, 60, '')) ?: 'dados').'-'.now()->format('Y-m-d-His').'.'.$format;
        $path = tempnam(sys_get_temp_dir(), 'gia-export-');

        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário da exportação.');
        }

        try {
            $this->writer->writeToPath($path, $data, $format);
            $bytes = (int) filesize($path);
            $stream = fopen($path, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Não foi possível ler o arquivo gerado.');
            }

            try {
                $payload = $this->transfer->publishStream($stream, $filename, self::FORMATS[$format], $bytes);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } finally {
            @unlink($path);
        }

        return [
            'url' => $payload['url'],
            'filename' => $payload['filename'],
            'format' => $format,
            'rows' => count($data->rows),
            'bytes' => $payload['bytes'],
            'expires_at' => $payload['expires_at'],
        ];
    }

    public function maxRows(): int
    {
        return (int) config('ai_assistant.exports.max_rows', 5000);
    }
}
