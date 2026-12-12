<?php

declare(strict_types=1);

namespace App\Support\Import\Readers;

use App\Support\Import\ImportFileException;
use Generator;
use Illuminate\Support\Str;

/**
 * Arquivo de importação aberto: escolhe a aba, separa o cabeçalho e entrega as linhas de dados
 * já alinhadas às colunas (linhas totalmente vazias são puladas).
 */
final class TabularFile
{
    /** @var list<string>|null */
    private ?array $headers = null;

    private function __construct(
        private readonly TabularReader $reader,
        public readonly string $format,
        private readonly ?string $sheet,
        private readonly int $headerRow,
    ) {}

    public static function open(string $path, string $filename, ?string $sheet = null, int $headerRow = 1): self
    {
        $extension = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));

        $format = match ($extension) {
            'xlsx', 'xlsm' => 'xlsx',
            'csv', 'txt', 'tsv' => 'csv',
            'json' => 'json',
            'xls' => throw new ImportFileException('Formato .xls antigo não é suportado. Abra no Excel e salve como .xlsx.'),
            default => throw new ImportFileException("Tipo de arquivo .{$extension} não suportado. Envie Excel (.xlsx), CSV ou JSON."),
        };

        $reader = match ($format) {
            'xlsx' => new XlsxReader($path),
            'csv' => new CsvReader($path),
            'json' => new JsonReader($path),
        };

        $sheets = $reader->sheets();

        return new self(
            $reader,
            $format,
            $sheet !== null && in_array($sheet, $sheets, true) ? $sheet : ($sheets[0] ?? null),
            max(1, $headerRow),
        );
    }

    /**
     * @return list<string>
     */
    public function sheets(): array
    {
        return $this->reader->sheets();
    }

    public function sheet(): ?string
    {
        return $this->sheet;
    }

    public function headerRow(): int
    {
        return $this->headerRow;
    }

    /**
     * Nomes das colunas, únicos e nunca vazios ("Coluna 3", "Nome (2)").
     *
     * @return list<string>
     */
    public function headers(): array
    {
        if ($this->headers !== null) {
            return $this->headers;
        }

        $raw = [];

        foreach ($this->reader->rows($this->sheet) as $line => $cells) {
            if ($line >= $this->headerRow) {
                $raw = $cells;

                break;
            }
        }

        if (trim(implode('', $raw)) === '') {
            throw new ImportFileException('A linha de cabeçalho está vazia. Confira a aba e a linha do cabeçalho.');
        }

        while ($raw !== [] && trim((string) end($raw)) === '') {
            array_pop($raw);
        }

        $headers = [];
        $seen = [];

        foreach ($raw as $index => $name) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
            $name = $name === '' ? 'Coluna '.($index + 1) : $name;
            $key = Str::lower($name);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $headers[] = $seen[$key] > 1 ? "{$name} ({$seen[$key]})" : $name;
        }

        return $this->headers = $headers;
    }

    /**
     * Linhas de dados (depois do cabeçalho), indexadas pelo número da linha no arquivo.
     *
     * @return Generator<int, list<string>>
     */
    public function dataRows(): Generator
    {
        $width = count($this->headers());

        foreach ($this->reader->rows($this->sheet) as $line => $cells) {
            if ($line <= $this->headerRow) {
                continue;
            }

            $cells = array_slice($cells, 0, $width);

            if (trim(implode('', $cells)) === '') {
                continue;
            }

            yield $line => array_pad(array_map(fn ($cell) => (string) $cell, $cells), $width, '');
        }
    }

    /**
     * @return array{sample: list<list<string>>, total: int}
     */
    public function sampleAndCount(int $sampleSize, int $countLimit): array
    {
        $sample = [];
        $total = 0;

        foreach ($this->dataRows() as $cells) {
            if (count($sample) < $sampleSize) {
                $sample[] = $cells;
            }

            $total++;

            if ($total > $countLimit) {
                break;
            }
        }

        return ['sample' => $sample, 'total' => $total];
    }
}
