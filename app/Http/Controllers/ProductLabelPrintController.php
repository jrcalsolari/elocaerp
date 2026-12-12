<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductLabels\PrintLabelsRequest;
use App\Models\Asset;
use App\Models\Product;
use App\Models\ProductLabel;
use App\Models\ProductLabelPrintConfig;
use App\Services\ProductLabels\ProductLabelPdfBuilder;
use App\Services\ProductLabels\ProductLabelPrintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ProductLabelPrintController extends Controller
{
    public function print(PrintLabelsRequest $request, ProductLabelPrintService $printService, ProductLabelPdfBuilder $pdfBuilder): View|RedirectResponse|Response
    {
        return $this->renderPrint($request->validated(), $printService, $pdfBuilder);
    }

    public function printFromQuery(ProductLabelPrintService $printService, ProductLabelPdfBuilder $pdfBuilder): View|RedirectResponse|Response
    {
        $payload = $this->normalizeQueryPayload(request()->query());

        if ($payload === null) {
            abort(404);
        }

        return $this->renderPrint($payload, $printService, $pdfBuilder);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function renderPrint(array $validated, ProductLabelPrintService $printService, ProductLabelPdfBuilder $pdfBuilder): View|RedirectResponse|Response
    {
        [$label, $sourceType, $mappings] = $this->resolvePrintContext($validated);

        $skipCells = (int) ($validated['skip_cells'] ?? 0);
        $quantities = $validated['quantities'] ?? [];

        if ($sourceType === 'asset') {
            $assets = Asset::query()
                ->with(['product.category', 'product.ncm', 'product.attachments', 'warehouse', 'branch'])
                ->whereIn('id', $validated['asset_ids'] ?? [])
                ->get();

            if ($assets->isEmpty()) {
                return back()->withErrors(['asset_ids' => 'Nenhum bem válido selecionado.']);
            }

            $items = $printService->normalizeAssetPrintItems($assets, $quantities);
        } else {
            $products = Product::query()
                ->catalogProducts()
                ->with(['category', 'ncm', 'attachments'])
                ->whereIn('id', $validated['product_ids'] ?? [])
                ->get();

            if ($products->isEmpty()) {
                return back()->withErrors(['product_ids' => 'Nenhum produto válido selecionado.']);
            }

            $items = $printService->normalizeProductPrintItems($products, $quantities);
        }

        $sheet = $printService->buildSheet($label, $items, $skipCells, placeholderMappings: $mappings);

        if (($validated['format'] ?? null) === 'pdf') {
            return $pdfBuilder->toResponse($sheet, 'etiquetas-'.$label->name.'.pdf');
        }

        return view('products.prints.labels', $sheet);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: ProductLabel, 1: string, 2: array<string, string>}
     */
    private function resolvePrintContext(array $validated): array
    {
        if (! empty($validated['print_config_id'])) {
            $config = ProductLabelPrintConfig::query()
                ->with('productLabel')
                ->where('active', true)
                ->findOrFail($validated['print_config_id']);

            $label = $config->productLabel;
            abort_unless($label !== null && $label->active, 404);

            return [
                $label,
                $config->source_type,
                $config->placeholder_mappings ?? [],
            ];
        }

        $label = ProductLabel::query()->active()->findOrFail($validated['product_label_id']);

        return [
            $label,
            (string) $validated['source_type'],
            $validated['placeholder_mappings'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    private function normalizeQueryPayload(array $query): ?array
    {
        if (! empty($query['print_config_id'])) {
            $sourceType = $query['source_type'] ?? null;
            $hasProducts = ! empty($query['product_ids']);
            $hasAssets = ! empty($query['asset_ids']);

            if (! $hasProducts && ! $hasAssets) {
                return null;
            }

            return [
                'print_config_id' => $query['print_config_id'],
                'source_type' => $sourceType ?? ($hasAssets ? 'asset' : 'product'),
                'product_ids' => $hasProducts ? array_filter(explode(',', (string) $query['product_ids'])) : [],
                'asset_ids' => $hasAssets ? array_filter(explode(',', (string) $query['asset_ids'])) : [],
                'skip_cells' => (int) ($query['skip_cells'] ?? 0),
                'format' => $query['format'] ?? null,
                'quantities' => $this->normalizeQuantitiesFromQuery($query),
            ];
        }

        $labelId = $query['product_label_id'] ?? null;
        $sourceType = $query['source_type'] ?? 'product';

        if (! $labelId) {
            return null;
        }

        if ($sourceType === 'asset') {
            $ids = array_filter(explode(',', (string) ($query['asset_ids'] ?? '')));

            if ($ids === []) {
                return null;
            }

            return [
                'product_label_id' => $labelId,
                'source_type' => 'asset',
                'asset_ids' => $ids,
                'placeholder_mappings' => is_array($query['mappings'] ?? null) ? $query['mappings'] : [],
                'skip_cells' => (int) ($query['skip_cells'] ?? 0),
                'format' => $query['format'] ?? null,
                'quantities' => $this->normalizeQuantitiesFromQuery($query, 'asset_'),
            ];
        }

        $productIds = array_filter(explode(',', (string) ($query['product_ids'] ?? '')));

        if ($productIds === []) {
            return null;
        }

        return [
            'product_label_id' => $labelId,
            'source_type' => 'product',
            'product_ids' => $productIds,
            'placeholder_mappings' => is_array($query['mappings'] ?? null) ? $query['mappings'] : [],
            'skip_cells' => (int) ($query['skip_cells'] ?? 0),
            'format' => $query['format'] ?? null,
            'quantities' => $this->normalizeQuantitiesFromQuery($query),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, int>
     */
    private function normalizeQuantitiesFromQuery(array $query, string $prefix = 'qty_'): array
    {
        $quantities = [];

        foreach ($query as $key => $value) {
            if (! is_string($key) || ! str_starts_with($key, $prefix)) {
                continue;
            }

            $id = substr($key, strlen($prefix));
            if ($id !== '') {
                $quantities[$id] = max(1, (int) $value);
            }
        }

        return $quantities;
    }
}
