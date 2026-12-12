<?php

namespace App\Reports;

use App\Support\Http\LambdaPayload;
use Symfony\Component\HttpFoundation\Response;

class ReportCsvExporter
{
    public function download(ReportResult $result, string $filename = 'relatorio.csv'): Response
    {
        $path = tempnam(sys_get_temp_dir(), 'gestaohub-report-');

        if ($path === false) {
            abort(500, 'Não foi possível criar o relatório.');
        }

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            abort(500, 'Não foi possível criar o relatório.');
        }

        fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($handle, array_column($result->columns, 'label'), ';');

        foreach ($result->rows as $row) {
            $line = [];
            foreach ($result->columns as $column) {
                $line[] = $row[$column['key']] ?? '';
            }
            fputcsv($handle, $line, ';');
        }

        fclose($handle);

        return app(LambdaPayload::class)->fromPath($path, $filename, 'text/csv; charset=UTF-8');
    }
}
