<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Export\CatalogListExportService;
use App\Support\Export\CatalogListExportRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait ExportsCatalogList
{
    protected function exportCatalogList(Request $request, string $registryKey): StreamedResponse|Response
    {
        $registry = app(CatalogListExportRegistry::class);
        $service = app(CatalogListExportService::class);

        return $service->export($request, $registry->get($registryKey));
    }
}
