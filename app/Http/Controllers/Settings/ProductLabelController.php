<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\ProductLabels\StoreProductLabelRequest;
use App\Http\Requests\ProductLabels\UpdateProductLabelDesignRequest;
use App\Http\Requests\ProductLabels\UpdateProductLabelRequest;
use App\Models\ProductLabel;
use App\Services\ProductLabels\ProductLabelPdfBuilder;
use App\Services\ProductLabels\ProductLabelPrintService;
use App\Services\ProductLabels\ProductLabelService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\ProductLabels\PaperPresets;
use App\Support\ProductLabels\ProductLabelPrintBootstrap;
use App\Support\Tql\ProductLabelTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductLabelController extends Controller
{
    use DestroysLookupItem;
    use ExportsCatalogList;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = ProductLabelTqlFields::definitions();
        $query = ProductLabel::query();
        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            ProductLabelTqlFields::labels(),
            ['name', 'paper_preset'],
        );

        $paperPresets = collect(PaperPresets::all())
            ->map(fn ($preset, $key) => ['key' => $key, 'label' => $preset['label']])
            ->values();

        return Inertia::render('Settings/ProductLabels/Index', [
            'labels' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'paper_preset', 'columns', 'rows', 'is_default', 'active', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('product-labels'),
            'paperPresets' => $paperPresets,
            ...ProductLabelPrintBootstrap::props(),
            'modalProps' => $this->resolveProductLabelModalProps($request, $paperPresets),
        ]);
    }

    /**
     * @param  Collection<int, array{key: string, label: string}>  $paperPresets
     * @return array<string, mixed>|null
     */
    protected function resolveProductLabelModalProps(Request $request, $paperPresets): ?array
    {
        return match ($request->input('_modal')) {
            'create' => ['record' => null, 'paperPresets' => $paperPresets],
            'edit' => $this->resolveEditModalProps(
                $request,
                ProductLabel::class,
                fn (ProductLabel $label) => ['record' => $label, 'paperPresets' => $paperPresets],
            ),
            'studio' => $this->resolveEditModalProps(
                $request,
                ProductLabel::class,
                fn (ProductLabel $label) => $this->studioProps($label),
            ),
            default => null,
        };
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'product-labels');
    }

    public function store(StoreProductLabelRequest $request, ProductLabelService $labels): RedirectResponse
    {
        $data = $labels->mergePresetData($request->validated());
        $label = ProductLabel::query()->create($data);

        return $this->redirectToStudioOverlay($label, 'Modelo criado. Personalize o layout no designer.');
    }

    /**
     * Volta para a listagem com o designer aberto como overlay (o studio é um modal da própria tela).
     */
    protected function redirectToStudioOverlay(ProductLabel $label, string $message): RedirectResponse
    {
        return redirect()
            ->route('settings.product-labels.index')
            ->with('workspace_modal', [
                'type' => 'studio',
                'recordId' => $label->id,
                'data' => [],
            ])
            ->with('success', $message);
    }

    public function update(UpdateProductLabelRequest $request, ProductLabel $productLabel, ProductLabelService $labels): RedirectResponse
    {
        $data = $labels->mergePresetData($request->validated(), $productLabel);
        $productLabel->update($data);

        return back()->with('success', 'Modelo atualizado.');
    }

    public function studio(ProductLabel $productLabel): Response
    {
        return Inertia::render('Settings/ProductLabels/Studio/LabelStudio', $this->studioProps($productLabel));
    }

    /**
     * @return array<string, mixed>
     */
    protected function studioProps(ProductLabel $productLabel): array
    {
        $paperPresets = collect(PaperPresets::all())
            ->map(fn ($preset, $key) => ['key' => $key, 'label' => $preset['label']])
            ->values();

        return [
            'label' => $productLabel,
            'paperPresets' => $paperPresets,
            'previewUrl' => route('settings.product-labels.preview', $productLabel),
        ];
    }

    public function updateDesign(UpdateProductLabelDesignRequest $request, ProductLabel $productLabel): RedirectResponse
    {
        $productLabel->update(['design' => $request->validated('design')]);

        return back()->with('success', 'Layout salvo.');
    }

    public function preview(
        ProductLabel $productLabel,
        ProductLabelPrintService $printService,
        ProductLabelPdfBuilder $pdfBuilder,
    ) {
        $sheet = $printService->buildPreviewSheet($productLabel, $printService->previewSamples($productLabel));

        if (request()->query('format') === 'pdf') {
            return $pdfBuilder->toResponse($sheet, 'preview-'.$productLabel->name.'.pdf');
        }

        return view('products.prints.labels', $sheet);
    }

    public function destroy(ProductLabel $productLabel): RedirectResponse
    {
        return $this->destroyLookupItem($productLabel, ProductLabel::class, 'Modelo removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, ProductLabel::class, 'Modelos removidos.');
    }
}
