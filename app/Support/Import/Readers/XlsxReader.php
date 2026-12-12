<?php

declare(strict_types=1);

namespace App\Support\Import\Readers;

use App\Support\Import\ImportFileException;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use Generator;
use Illuminate\Support\Str;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Leitor nativo de .xlsx (ZipArchive + XMLReader), sem dependência externa.
 *
 * A planilha é lida linha a linha direto do zip, então arquivos grandes não sobem inteiros para a memória.
 * Datas formatadas viram Y-m-d (ou Y-m-d H:i), booleanos viram "sim"/"não".
 */
final class XlsxReader implements TabularReader
{
    private const RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @var array<string, string>|null nome da aba => entrada no zip */
    private ?array $sheetEntries = null;

    /** @var list<string>|null */
    private ?array $sharedStrings = null;

    /** @var array<int, true>|null */
    private ?array $dateStyles = null;

    public function __construct(private readonly string $path)
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportFileException('Arquivo Excel corrompido ou inválido. Salve novamente como .xlsx.');
        }

        $zip->close();
    }

    public function sheets(): array
    {
        return array_keys($this->sheetEntries());
    }

    public function rows(?string $sheet = null): Generator
    {
        $entries = $this->sheetEntries();
        $sheet = $sheet !== null && isset($entries[$sheet]) ? $sheet : array_key_first($entries);
        $entry = $entries[$sheet];
        $sharedStrings = $this->sharedStrings();
        $dateStyles = $this->dateStyles();

        $reader = new XMLReader;

        if (! @$reader->open('zip://'.$this->path.'#'.$entry, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new ImportFileException("Não foi possível ler a aba \"{$sheet}\".");
        }

        try {
            $line = 0;

            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $line = (int) ($reader->getAttribute('r') ?: $line + 1);
                $document = new DOMDocument;
                $row = $reader->expand($document);

                if (! $row instanceof DOMElement) {
                    continue;
                }

                $cells = [];

                foreach ($row->childNodes as $cell) {
                    if (! $cell instanceof DOMElement || $cell->localName !== 'c') {
                        continue;
                    }

                    $index = self::columnIndex($cell->getAttribute('r')) ?? count($cells);
                    $cells[$index] = $this->cellValue($cell, $sharedStrings, $dateStyles);
                }

                if ($cells === []) {
                    continue;
                }

                $values = array_fill(0, max(array_keys($cells)) + 1, '');

                foreach ($cells as $index => $value) {
                    $values[$index] = $value;
                }

                yield $line => $values;
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Índice (base 0) da coluna de uma referência como "AB12".
     */
    public static function columnIndex(string $reference): ?int
    {
        if (! preg_match('/^([A-Z]+)\d*$/', $reference, $match)) {
            return null;
        }

        $index = 0;

        foreach (str_split($match[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    public static function excelDate(float $serial): string
    {
        $date = CarbonImmutable::create(1899, 12, 30)->addDays((int) floor($serial));
        $seconds = (int) round(($serial - floor($serial)) * 86400);

        return $seconds > 0 ? $date->addSeconds($seconds)->format('Y-m-d H:i') : $date->format('Y-m-d');
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, true>  $dateStyles
     */
    private function cellValue(DOMElement $cell, array $sharedStrings, array $dateStyles): string
    {
        $type = $cell->getAttribute('t');
        $value = '';
        $inline = null;

        foreach ($cell->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 'v') {
                $value = $child->textContent;
            } elseif ($child->localName === 'is') {
                $inline = $child;
            }
        }

        return match ($type) {
            's' => $sharedStrings[(int) $value] ?? '',
            'inlineStr' => $inline !== null ? self::domText($inline) : '',
            'b' => $value === '1' ? 'sim' : 'não',
            'str', 'e' => $value,
            default => $this->numericValue($value, isset($dateStyles[(int) $cell->getAttribute('s')])),
        };
    }

    private function numericValue(string $value, bool $isDate): string
    {
        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }

        if ($isDate) {
            return self::excelDate((float) $value);
        }

        if (stripos($value, 'e') !== false || strlen($value) > 15) {
            $float = (float) $value;

            if (floor($float) === $float && abs($float) < 1e18) {
                return number_format($float, 0, '.', '');
            }

            return rtrim(rtrim(sprintf('%.10F', $float), '0'), '.');
        }

        return $value;
    }

    /**
     * Texto de um nó <si>/<is>: <t> direto ou a soma dos <r><t> (texto rico), ignorando a fonética (<rPh>).
     */
    private static function domText(DOMElement $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 't') {
                $text .= $child->textContent;
            } elseif ($child->localName === 'r') {
                foreach ($child->childNodes as $run) {
                    if ($run instanceof DOMElement && $run->localName === 't') {
                        $text .= $run->textContent;
                    }
                }
            }
        }

        return $text;
    }

    /**
     * @return array<string, string>
     */
    private function sheetEntries(): array
    {
        if ($this->sheetEntries !== null) {
            return $this->sheetEntries;
        }

        $workbook = $this->xml('xl/workbook.xml');
        $relations = $this->xml('xl/_rels/workbook.xml.rels');
        $targets = [];

        foreach ($relations?->Relationship ?? [] as $relation) {
            $target = (string) $relation['Target'];
            $targets[(string) $relation['Id']] = str_starts_with($target, '/')
                ? ltrim($target, '/')
                : 'xl/'.ltrim($target, '/');
        }

        $sheets = [];

        foreach ($workbook?->sheets->sheet ?? [] as $sheet) {
            $id = (string) $sheet->attributes(self::RELATIONSHIP_NS)['id'];
            $sheets[(string) $sheet['name']] = $targets[$id] ?? 'xl/worksheets/sheet1.xml';
        }

        return $this->sheetEntries = $sheets !== [] ? $sheets : ['Planilha1' => 'xl/worksheets/sheet1.xml'];
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(): array
    {
        if ($this->sharedStrings !== null) {
            return $this->sharedStrings;
        }

        $strings = [];
        $reader = new XMLReader;

        if (@$reader->open('zip://'.$this->path.'#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_COMPACT)) {
            try {
                while ($reader->read()) {
                    if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                        $node = $reader->expand(new DOMDocument);
                        $strings[] = $node instanceof DOMElement ? self::domText($node) : '';
                    }
                }
            } finally {
                $reader->close();
            }
        }

        return $this->sharedStrings = $strings;
    }

    /**
     * Índices de estilo (cellXfs) que formatam datas.
     *
     * @return array<int, true>
     */
    private function dateStyles(): array
    {
        if ($this->dateStyles !== null) {
            return $this->dateStyles;
        }

        $styles = $this->xml('xl/styles.xml');

        if ($styles === null) {
            return $this->dateStyles = [];
        }

        $customDates = [];

        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $code = Str::lower((string) $format['formatCode']);
            $plain = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code) ?? '';

            if (preg_match('/(^|[^a-z])(d|m|y|yy|yyyy|dd|mm)([^a-z]|$)/', $plain) && ! str_contains($code, '0.0')) {
                $customDates[(int) $format['numFmtId']] = true;
            }
        }

        $dateStyles = [];
        $index = 0;

        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $formatId = (int) $xf['numFmtId'];

            if (($formatId >= 14 && $formatId <= 22) || ($formatId >= 45 && $formatId <= 47) || isset($customDates[$formatId])) {
                $dateStyles[$index] = true;
            }

            $index++;
        }

        return $this->dateStyles = $dateStyles;
    }

    private function xml(string $entry): ?SimpleXMLElement
    {
        $zip = new ZipArchive;

        if ($zip->open($this->path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $raw = $zip->getFromName($entry);
        } finally {
            $zip->close();
        }

        if ($raw === false || $raw === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }
}
