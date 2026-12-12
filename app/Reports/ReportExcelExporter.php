<?php

namespace App\Reports;

use App\Reports\Support\ReportTotalsLabels;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ReportExcelExporter
{
    public function download(ReportResult $result, string $filename = 'relatorio.xlsx'): StreamedResponse
    {
        return response()->streamDownload(function () use ($result) {
            $tmp = tempnam(sys_get_temp_dir(), 'gestaohub-xlsx-');
            if ($tmp === false) {
                throw new \RuntimeException('Não foi possível criar arquivo temporário para exportação Excel.');
            }

            $path = $tmp.'.xlsx';
            @unlink($tmp);

            $this->writeWorkbook($path, $result);

            readfile($path);
            @unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function writeWorkbook(string $path, ReportResult $result): void
    {
        $rows = [];

        $headerCells = [];
        foreach ($result->columns as $index => $column) {
            $headerCells[] = $this->inlineCell($index + 1, 1, $column['label']);
        }
        $rows[] = '<row r="1">'.implode('', $headerCells).'</row>';

        $rowNumber = 2;
        foreach ($result->rows as $row) {
            $cells = [];
            foreach ($result->columns as $index => $column) {
                $value = (string) ($row[$column['key']] ?? '');
                $cells[] = $this->inlineCell($index + 1, $rowNumber, $value);
            }
            $rows[] = '<row r="'.$rowNumber.'">'.implode('', $cells).'</row>';
            $rowNumber++;
        }

        if ($result->totals !== []) {
            $rowNumber++;
            $cells = [];
            $col = 1;
            foreach ($result->totals as $key => $value) {
                $label = ReportTotalsLabels::label($key);
                $cells[] = $this->inlineCell($col, $rowNumber, "{$label}: {$value}");
                $col++;
            }
            $rows[] = '<row r="'.$rowNumber.'">'.implode('', $cells).'</row>';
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
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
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

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Relatorio" sheetId="1" r:id="rId1"/></sheets>'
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
}
