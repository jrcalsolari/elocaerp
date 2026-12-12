<?php

declare(strict_types=1);

namespace App\Support\Import\Readers;

use App\Support\Import\ImportFileException;
use Generator;

/**
 * CSV/TXT em streaming: detecta BOM, codificação (UTF-8 ou Windows-1252) e separador (; , tab |).
 */
final class CsvReader implements TabularReader
{
    private string $delimiter;

    private bool $convertEncoding;

    public function __construct(private readonly string $path)
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new ImportFileException('Não foi possível ler o arquivo CSV.');
        }

        $head = (string) fread($handle, 65536);
        fclose($handle);

        $head = $this->withoutBom($head);
        $this->convertEncoding = $head !== '' && ! mb_check_encoding($this->completeUtf8Prefix($head), 'UTF-8');
        $this->delimiter = self::detectDelimiter((string) strtok($head, "\n"));
    }

    public function sheets(): array
    {
        return ['Planilha'];
    }

    public function delimiter(): string
    {
        return $this->delimiter;
    }

    public function rows(?string $sheet = null): Generator
    {
        $handle = @fopen($this->path, 'rb');

        if ($handle === false) {
            throw new ImportFileException('Não foi possível ler o arquivo CSV.');
        }

        try {
            if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            $line = 0;

            while (($row = fgetcsv($handle, 0, $this->delimiter, '"', '')) !== false) {
                $line++;

                if ($row === [null]) {
                    continue;
                }

                yield $line => array_map(fn ($cell) => $this->text((string) $cell), $row);
            }
        } finally {
            fclose($handle);
        }
    }

    public static function detectDelimiter(string $firstLine): string
    {
        $counts = [];

        foreach ([';', ',', "\t", '|'] as $candidate) {
            $counts[$candidate] = substr_count($firstLine, $candidate);
        }

        arsort($counts);

        return reset($counts) > 0 ? (string) array_key_first($counts) : ',';
    }

    private function text(string $cell): string
    {
        return $this->convertEncoding ? mb_convert_encoding($cell, 'UTF-8', 'Windows-1252') : $cell;
    }

    private function withoutBom(string $contents): string
    {
        return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
    }

    /**
     * O bloco lido pode cortar um caractere multibyte no fim: descarta o pedaço incompleto antes de checar.
     */
    private function completeUtf8Prefix(string $contents): string
    {
        return mb_strcut($contents, 0, strlen($contents) - 4, 'UTF-8') ?: $contents;
    }
}
