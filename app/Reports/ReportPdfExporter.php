<?php

namespace App\Reports;

use App\Reports\Support\ReportTotalsLabels;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Services\ProductLabels\ProductLabelImageLoader;
use FPDF;
use Symfony\Component\HttpFoundation\Response;

class ReportPdfExporter
{
    public function __construct(
        private readonly CompanyLogoService $companyLogo,
        private readonly TenantSettingService $tenantSettings,
        private readonly ProductLabelImageLoader $images,
    ) {}

    public function download(ReportResult $result, string $filename = 'relatorio.pdf', bool $inline = false): Response
    {
        $columns = $result->columns;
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
        $pdf->Cell(0, 8, $this->encode($result->label), 0, 1);
        $pdf->Ln(2);

        $pdf->SetFont('Arial', 'B', 8);
        foreach ($columns as $column) {
            $pdf->Cell($columnWidth, 6, $this->encode($column['label']), 1, 0);
        }
        $pdf->Ln();

        $pdf->SetFont('Arial', '', 7);
        foreach ($result->rows as $row) {
            foreach ($columns as $column) {
                $value = (string) ($row[$column['key']] ?? '');
                $pdf->Cell($columnWidth, 5, $this->encode(mb_substr($value, 0, 48)), 1, 0);
            }
            $pdf->Ln();
        }

        if ($result->totals !== []) {
            $pdf->Ln(3);
            $pdf->SetFont('Arial', 'B', 9);
            foreach ($result->totals as $key => $value) {
                $label = ReportTotalsLabels::label($key);
                $pdf->Cell(0, 5, $this->encode("{$label}: {$value}"), 0, 1);
            }
        }

        $disposition = $inline
            ? 'inline; filename="'.$filename.'"'
            : 'attachment; filename="'.$filename.'"';

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
        ]);
    }

    private function drawBrandingHeader(FPDF $pdf, float $margin): float
    {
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

        $path = tempnam(sys_get_temp_dir(), 'locerp-report-');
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
