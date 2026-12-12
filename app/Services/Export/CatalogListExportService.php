<?php

namespace App\Services\Export;

use App\Support\Export\CatalogListExportHandler;
use App\Support\Export\TabularExportData;
use App\Support\Export\TabularFileWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogListExportService
{
    public function __construct(
        private readonly TabularFileWriter $writer,
    ) {}

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function availableColumns(CatalogListExportHandler $handler): array
    {
        return $handler->availableColumns();
    }

    public function export(
        Request $request,
        CatalogListExportHandler $handler,
        bool $applyListFilters = true,
    ): StreamedResponse|Response {
        if ($permission = $handler->permission()) {
            Gate::authorize($permission);
        }

        $format = strtolower((string) $request->query('format', 'xlsx'));
        if (! in_array($format, ['xlsx', 'csv', 'txt', 'pdf'], true)) {
            abort(422, 'Formato de exportação inválido.');
        }

        $available = collect($handler->availableColumns());
        $availableKeys = $available->pluck('key')->all();
        $requestedColumns = $request->query('columns', $availableKeys);

        if (! is_array($requestedColumns)) {
            $requestedColumns = [$requestedColumns];
        }

        $selectedKeys = array_values(array_filter(
            array_map('strval', $requestedColumns),
            fn (string $key) => in_array($key, $availableKeys, true),
        ));

        if ($selectedKeys === []) {
            abort(422, 'Selecione ao menos uma coluna para exportar.');
        }

        if ($format === 'pdf') {
            try {
                $this->writer->validatePdfColumns(count($selectedKeys));
            } catch (InvalidArgumentException $exception) {
                abort(422, $exception->getMessage());
            }
        }

        $columns = $available
            ->filter(fn (array $column) => in_array($column['key'], $selectedKeys, true))
            ->values()
            ->all();

        $query = $handler->buildQuery($request, $applyListFilters);
        $maxRows = (int) config('catalog_export.max_rows', 10000);
        $rows = [];
        $count = 0;

        $query->chunk(100, function ($records) use (&$rows, &$count, $handler, $selectedKeys, $maxRows) {
            foreach ($records as $record) {
                if ($count >= $maxRows) {
                    return false;
                }

                $rows[] = $handler->mapRow($record, $selectedKeys);
                $count++;
            }
        });

        $extension = match ($format) {
            'xlsx' => 'xlsx',
            'csv' => 'csv',
            'txt' => 'txt',
            'pdf' => 'pdf',
        };

        $filename = $handler->filenamePrefix().'-'.now()->format('Y-m-d').'.'.$extension;
        $data = new TabularExportData($handler->title(), $columns, $rows);

        return $this->writer->download($data, $format, $filename);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDownloadPayload(
        CatalogListExportHandler $handler,
        string $exportRouteName,
        string $format,
        array $columnKeys,
        ?string $search = null,
        ?string $tql = null,
    ): array {
        if ($permission = $handler->permission()) {
            if (! Auth::user()?->can($permission)) {
                return ['error' => "Sem permissão para esta operação ({$permission})."];
            }
        }

        $format = strtolower($format);
        if (! in_array($format, ['xlsx', 'csv', 'txt', 'pdf'], true)) {
            return ['error' => 'Formato inválido. Use xlsx, csv, txt ou pdf.'];
        }

        if ($columnKeys === []) {
            $available = $handler->availableColumns();

            return [
                'needs_columns' => true,
                'available_columns' => $available,
                'column_keys' => collect($available)->pluck('key')->values()->all(),
                'pdf_max_columns' => $this->writer->pdfMaxColumns(),
                'hint' => 'Se o usuário disser sim, todas ou todas as colunas, chame ExportCatalogListTool com all_columns=true.',
            ];
        }

        if ($format === 'pdf' && count($columnKeys) > $this->writer->pdfMaxColumns()) {
            return [
                'error' => 'PDF aceita no máximo '.$this->writer->pdfMaxColumns().' colunas. Selecione menos colunas.',
                'pdf_max_columns' => $this->writer->pdfMaxColumns(),
            ];
        }

        $availableKeys = collect($handler->availableColumns())->pluck('key')->all();
        $validKeys = array_values(array_filter(
            $columnKeys,
            fn (string $key) => in_array($key, $availableKeys, true),
        ));

        if ($validKeys === []) {
            return ['error' => 'Nenhuma coluna válida selecionada.'];
        }

        $params = [
            'format' => $format,
            'columns' => $validKeys,
        ];

        if ($search !== null && $search !== '') {
            $params['search'] = $search;
        }

        if ($tql !== null && $tql !== '') {
            $params['tql'] = $tql;
        }

        $filename = $handler->filenamePrefix().'-'.now()->format('Y-m-d').'.'.$format;

        return [
            'ok' => true,
            'format' => $format,
            'filename' => $filename,
            'row_count_hint' => 'all',
            'download_url' => route($exportRouteName, $params),
            'ui_actions' => [[
                'type' => 'offer_download',
                'filename' => $filename,
                'format' => $format,
                'url' => route($exportRouteName, $params),
            ]],
        ];
    }
}
