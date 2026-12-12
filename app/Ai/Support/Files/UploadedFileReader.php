<?php

namespace App\Ai\Support\Files;

use App\Support\Import\ImportFileException;
use App\Support\Import\Readers\XlsxReader;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Lê arquivos enviados à GIA (bucket temporário) e os converte para algo que o modelo entende.
 *
 * Planilhas (CSV, XLSX) viram tabela: cabeçalho + linhas. Documentos (PDF, DOCX, TXT, JSON, XML,
 * Markdown) viram texto. Sem dependências novas: XLSX/DOCX são lidos como ZIP+XML; PDF usa o
 * pdftotext quando o ambiente o tiver.
 */
class UploadedFileReader
{
    private const MAX_BYTES = 20 * 1024 * 1024;

    private const MAX_ROWS = 20000;

    private const TEXT_EXTENSIONS = ['txt', 'md', 'json', 'xml', 'html', 'htm', 'log', 'ofx', 'ret', 'rem'];

    public function __construct(
        private readonly TemporaryObjectTransfer $transfer,
    ) {}

    /**
     * @return array{kind: 'table', sheets: list<string>, sheet: string, header: list<string>, rows: list<list<string>>}|array{kind: 'text', text: string}
     */
    public function read(string $key, string $name, ?string $sheet = null): array
    {
        $this->transfer->assertIncomingKey($key);
        $disk = Storage::disk($this->transfer->diskName());

        if (! $disk->exists($key)) {
            throw new RuntimeException('O arquivo não está mais disponível (os envios expiram). Peça para enviar de novo.');
        }

        if ($disk->size($key) > self::MAX_BYTES) {
            throw new RuntimeException('Arquivo grande demais para leitura pela GIA (máximo 20 MB).');
        }

        return $this->parse((string) $disk->get($key), $name, $sheet);
    }

    /**
     * @return array{kind: 'table', sheets: list<string>, sheet: string, header: list<string>, rows: list<list<string>>}|array{kind: 'text', text: string}
     */
    public function parse(string $contents, string $name, ?string $sheet = null): array
    {
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));

        return match (true) {
            $extension === 'csv' || $extension === 'tsv' => $this->table($this->csvRows($contents), ['Planilha'], 'Planilha'),
            $extension === 'xlsx' || $extension === 'xlsm' => $this->xlsx($contents, $sheet),
            $extension === 'pdf' => ['kind' => 'text', 'text' => $this->pdfText($contents)],
            $extension === 'docx' => ['kind' => 'text', 'text' => $this->docxText($contents)],
            in_array($extension, self::TEXT_EXTENSIONS, true) => ['kind' => 'text', 'text' => $this->utf8($contents)],
            $extension === 'xls' => throw new RuntimeException('Formato .xls antigo não é suportado. Peça para salvar como .xlsx ou .csv.'),
            default => throw new RuntimeException("Tipo de arquivo .{$extension} não suportado. Envie CSV, XLSX, PDF, DOCX, TXT, JSON ou XML."),
        };
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $sheets
     * @return array{kind: 'table', sheets: list<string>, sheet: string, header: list<string>, rows: list<list<string>>}
     */
    private function table(array $rows, array $sheets, string $sheet): array
    {
        $rows = array_values(array_filter($rows, fn (array $row) => trim(implode('', $row)) !== ''));
        $header = array_map(fn (string $cell) => trim($cell), array_shift($rows) ?? []);

        foreach ($header as $index => $column) {
            if ($column === '') {
                $header[$index] = 'Coluna '.($index + 1);
            }
        }

        $width = count($header);
        $rows = array_map(fn (array $row) => array_pad(array_slice($row, 0, max($width, 1)), $width, ''), array_slice($rows, 0, self::MAX_ROWS));

        return ['kind' => 'table', 'sheets' => $sheets, 'sheet' => $sheet, 'header' => $header, 'rows' => $rows];
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $contents): array
    {
        $contents = $this->utf8($contents);
        $firstLine = strtok($contents, "\n") ?: '';
        $counts = [];

        foreach ([';', ',', "\t", '|'] as $candidate) {
            $counts[$candidate] = substr_count($firstLine, $candidate);
        }

        arsort($counts);
        $delimiter = (string) array_key_first($counts);

        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, $contents);
        rewind($handle);
        $rows = [];

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false && count($rows) <= self::MAX_ROWS) {
            $rows[] = array_map(fn ($cell) => (string) $cell, $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return array{kind: 'table', sheets: list<string>, sheet: string, header: list<string>, rows: list<list<string>>}
     */
    private function xlsx(string $contents, ?string $wantedSheet): array
    {
        $path = tempnam(sys_get_temp_dir(), 'gia-xlsx-');

        if ($path === false) {
            throw new RuntimeException('Não foi possível preparar a leitura da planilha.');
        }

        try {
            file_put_contents($path, $contents);

            try {
                $reader = new XlsxReader($path);
            } catch (ImportFileException) {
                throw new RuntimeException('Arquivo corrompido ou não é um documento Office válido.');
            }

            $sheets = $reader->sheets();
            $sheetName = $wantedSheet !== null && in_array($wantedSheet, $sheets, true) ? $wantedSheet : $sheets[0];
            $rows = [];

            foreach ($reader->rows($sheetName) as $cells) {
                $rows[] = $cells;

                if (count($rows) > self::MAX_ROWS) {
                    break;
                }
            }

            return $this->table($rows, $sheets, $sheetName);
        } finally {
            @unlink($path);
        }
    }

    private function docxText(string $contents): string
    {
        $zip = $this->openZip($contents);

        try {
            $xml = (string) $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }

        $xml = preg_replace(['/<\/w:p>/', '/<w:tab\/>/', '/<w:br\/>/'], ["\n", "\t", "\n"], $xml) ?? '';

        return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    private function pdfText(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gia-pdf-');

        if ($path === false) {
            throw new RuntimeException('Não foi possível preparar a leitura do PDF.');
        }

        try {
            file_put_contents($path, $contents);
            $result = Process::timeout(30)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);
        } catch (\Throwable) {
            throw new RuntimeException('A leitura de PDF não está disponível neste servidor. Peça o arquivo em CSV, XLSX ou TXT.');
        } finally {
            @unlink($path);
        }

        if (! $result->successful()) {
            throw new RuntimeException('A leitura de PDF não está disponível neste servidor. Peça o arquivo em CSV, XLSX ou TXT.');
        }

        $text = trim($result->output());

        if ($text === '') {
            throw new RuntimeException('O PDF não tem texto selecionável (provavelmente é uma imagem escaneada).');
        }

        return $text;
    }

    private function openZip(string $contents): ZipArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'gia-zip-');
        file_put_contents((string) $path, $contents);
        $zip = new ZipArchive;
        $opened = $zip->open((string) $path);
        @unlink((string) $path);

        if ($opened !== true) {
            throw new RuntimeException('Arquivo corrompido ou não é um documento Office válido.');
        }

        return $zip;
    }

    private function utf8(string $contents): string
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        return mb_check_encoding($contents, 'UTF-8') ? $contents : mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
    }
}
