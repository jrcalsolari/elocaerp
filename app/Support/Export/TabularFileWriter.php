<?php

namespace App\Support\Export;

use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Services\ProductLabels\ProductLabelImageLoader;
use App\Support\Http\LambdaPayload;
use FPDF;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

class TabularFileWriter
{
    public function __construct(
        private readonly ?CompanyLogoService $companyLogo = null,
        private readonly ?TenantSettingService $tenantSettings = null,
        private readonly ?ProductLabelImageLoader $images = null,
    ) {}

    public function pdfMaxColumns(): int
    {
        return (int) config('catalog_export.pdf_max_columns', 8);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function validatePdfColumns(int $columnCount): void
    {
        $max = $this->pdfMaxColumns();

        if ($columnCount > $max) {
            throw new InvalidArgumentException("PDF aceita no máximo {$max} colunas. Selecione menos colunas.");
        }
    }

    public function download(TabularExportData $data, string $format, string $filename): Response
    {
        return match ($format) {
            'xlsx' => $this->downloadXlsx($data, $filename),
            'csv' => $this->downloadCsv($data, $filename),
            'txt' => $this->downloadTxt($data, $filename),
            'pdf' => $this->downloadPdf($data, $filename),
            default => throw new InvalidArgumentException("Formato de exportação inválido: {$format}"),
        };
    }

    public function downloadXlsx(TabularExportData $data, string $filename): Response
    {
        $path = $this->temporaryExportPath('xlsx');
        $this->writeXlsxToPath($path, $data);

        return app(LambdaPayload::class)->fromPath(
            $path,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    /**
     * Grava o arquivo no caminho informado (usado por exportações que geram link de download).
     *
     * @throws InvalidArgumentException
     */
    public function writeToPath(string $path, TabularExportData $data, string $format): void
    {
        match ($format) {
            'xlsx' => $this->writeXlsxToPath($path, $data),
            'csv' => $this->writeCsvToPath($path, $data),
            'pdf' => file_put_contents($path, $this->pdfContents($data)),
            default => throw new InvalidArgumentException("Formato de exportação inválido: {$format}"),
        };
    }

    public function downloadCsv(TabularExportData $data, string $filename): Response
    {
        $path = $this->temporaryExportPath('csv');
        $this->writeCsvToPath($path, $data);

        return app(LambdaPayload::class)->fromPath($path, $filename, 'text/csv; charset=UTF-8');
    }

    public function writeCsvToPath(string $path, TabularExportData $data): void
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException('Não foi possível criar arquivo temporário para exportação CSV.');
        }

        fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($handle, array_column($data->columns, 'label'), ';', '"', '\\');

        foreach ($data->rows as $row) {
            $line = [];
            foreach ($data->columns as $column) {
                $line[] = (string) ($row[$column['key']] ?? '');
            }
            fputcsv($handle, $line, ';', '"', '\\');
        }

        fclose($handle);
    }

    public function downloadTxt(TabularExportData $data, string $filename): Response
    {
        $path = $this->temporaryExportPath('txt');
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException('Não foi possível criar arquivo temporário para exportação TXT.');
        }

        fwrite($handle, implode("\t", array_column($data->columns, 'label'))."\n");

        foreach ($data->rows as $row) {
            $line = [];
            foreach ($data->columns as $column) {
                $line[] = (string) ($row[$column['key']] ?? '');
            }
            fwrite($handle, implode("\t", $line)."\n");
        }

        fclose($handle);

        return app(LambdaPayload::class)->fromPath($path, $filename, 'text/plain; charset=UTF-8');
    }

    public function downloadPdf(TabularExportData $data, string $filename): Response
    {
        return app(LambdaPayload::class)->fromContents($this->pdfContents($data), $filename, 'application/pdf');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function pdfContents(TabularExportData $data): string
    {
        $this->validatePdfColumns(count($data->columns));

        $columns = $data->columns;
        $columnCount = max(1, count($columns));
        $pageWidth = 297;
        $margin = 10;
        $usableWidth = $pageWidth - (2 * $margin);
        $columnWidth = $usableWidth / $columnCount;

        $pdf = new FPDF('L', 'mm', 'A4');
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $cursorY = $this->drawBrandingHeader($pdf, $margin);

        $pdf->SetXY($margin, $cursorY);
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 8, $this->encode($data->title), 0, 1);
        $pdf->Ln(2);

        $pdf->SetFont('Arial', 'B', 8);
        foreach ($columns as $column) {
            $pdf->Cell($columnWidth, 6, $this->encode($column['label']), 1, 0);
        }
        $pdf->Ln();

        $pdf->SetFont('Arial', '', 7);
        foreach ($data->rows as $row) {
            foreach ($columns as $column) {
                $value = (string) ($row[$column['key']] ?? '');
                $pdf->Cell($columnWidth, 5, $this->encode(mb_substr($value, 0, 48)), 1, 0);
            }
            $pdf->Ln();
        }

        return $pdf->Output('S');
    }

    private function temporaryExportPath(string $extension): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gestaohub-export-');

        if ($tmp === false) {
            throw new \RuntimeException('Não foi possível criar arquivo temporário para exportação.');
        }

        $path = $tmp.'.'.$extension;
        @unlink($tmp);

        return $path;
    }

    public function writeXlsxToPath(string $path, TabularExportData $data): void
    {
        $rows = [];

        $headerCells = [];
        foreach ($data->columns as $index => $column) {
            $headerCells[] = $this->inlineCell($index + 1, 1, $column['label']);
        }
        $rows[] = '<row r="1">'.implode('', $headerCells).'</row>';

        $rowNumber = 2;
        foreach ($data->rows as $row) {
            $cells = [];
            foreach ($data->columns as $index => $column) {
                $value = (string) ($row[$column['key']] ?? '');
                $cells[] = $this->inlineCell($index + 1, $rowNumber, $value);
            }
            $rows[] = '<row r="'.$rowNumber.'">'.implode('', $cells).'</row>';
            $rowNumber++;
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.implode('', $rows).'</sheetData>'
            .'</worksheet>';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível gerar arquivo Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($data->title));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();
    }

    private function inlineCell(int $columnIndex, int $rowNumber, string $value): string
    {
        $ref = $this->columnLetter($columnIndex).$rowNumber;

        if ($value !== '' && is_numeric(str_replace([',', '.'], '', $value))) {
            $normalized = str_replace(',', '.', preg_replace('/[^\d,.-]/', '', $value) ?? $value);

            if (is_numeric($normalized)) {
                return '<c r="'.$ref.'"><v>'.$normalized.'</v></c>';
            }
        }

        return '<c r="'.$ref.'" t="inlineStr"><is><t>'.$this->xmlEscape($value).'</t></is></c>';
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(string $sheetName): string
    {
        $safeName = htmlspecialchars(mb_substr($sheetName, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$safeName.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="1"><xf/></cellXfs>'
            .'</styleSheet>';
    }

    private function drawBrandingHeader(FPDF $pdf, float $margin): float
    {
        if ($this->companyLogo === null || $this->tenantSettings === null || $this->images === null) {
            return $margin;
        }

        $logoSrc = $this->companyLogo->printSrc();
        $companyName = (string) $this->tenantSettings->get('company_name', config('app.name'));
        $y = $margin;
        $textX = $margin;

        if ($logoSrc !== null && $logoSrc !== '') {
            $bytes = $this->images->load($logoSrc);
            if ($bytes !== '') {
                $placed = $this->placeImageBytes($pdf, $bytes, $margin, $y, 24);
                if ($placed) {
                    $textX = $margin + 28;
                }
            }
        }

        if ($companyName !== '') {
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->SetTextColor(17, 24, 39);
            $pdf->SetXY($textX, $y + 4);
            $pdf->Cell(0, 6, $this->encode($companyName), 0, 1);
        }

        $pdf->SetDrawColor(229, 231, 235);
        $pdf->Line($margin, $y + 18, 287, $y + 18);

        return $y + 24;
    }

    private function placeImageBytes(FPDF $pdf, string $bytes, float $x, float $y, float $widthMm): bool
    {
        $info = @getimagesizefromstring($bytes);
        $ext = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($ext === null) {
            return false;
        }

        $path = tempnam(sys_get_temp_dir(), 'locerp-export-');
        if ($path === false) {
            return false;
        }

        $file = $path.'.'.$ext;

        try {
            file_put_contents($file, $bytes);
            $heightMm = 0;
            if (is_array($info) && ($info[0] ?? 0) > 0) {
                $heightMm = $widthMm * ((float) $info[1] / (float) $info[0]);
            }
            $pdf->Image($file, $x, $y, $widthMm, $heightMm > 0 ? $heightMm : 0);

            return true;
        } finally {
            @unlink($file);
            @unlink($path);
        }
    }

    private function encode(string $text): string
    {
        $converted = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);

        return $converted !== false ? $converted : $text;
    }
}
