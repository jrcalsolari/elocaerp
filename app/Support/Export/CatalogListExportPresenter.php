<?php

namespace App\Support\Export;

use App\Support\Import\ImportConfigPresenter;

final class CatalogListExportPresenter
{
    /**
     * O botão "Importar" vem junto: toda listagem com exportação de um cadastro importável ganha a importação.
     *
     * @return array{route: string, columns: array<int, array{key: string, label: string}>, pdfMaxColumns: int, import: ?array<string, string>}|null
     */
    public static function config(string $registryKey): ?array
    {
        $registry = app(CatalogListExportRegistry::class);

        if (! $registry->has($registryKey)) {
            return null;
        }

        return [
            'route' => $registry->exportRoute($registryKey),
            'columns' => $registry->get($registryKey)->availableColumns(),
            'pdfMaxColumns' => (int) config('catalog_export.pdf_max_columns', 8),
            'import' => ImportConfigPresenter::config($registryKey),
        ];
    }
}
