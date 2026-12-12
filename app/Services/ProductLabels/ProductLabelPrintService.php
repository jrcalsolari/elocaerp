<?php

namespace App\Services\ProductLabels;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductLabel;
use Illuminate\Support\Collection;

class ProductLabelPrintService
{
    public function __construct(
        private readonly ProductLabelPlaceholderResolver $placeholders,
        private readonly ProductLabelBarcodeRenderer $barcodes,
        private readonly ProductLabelQrCodeRenderer $qrCodes,
    ) {}

    /**
     * @param  list<array{type: string, product?: Product, asset?: Asset, quantity: int}>  $items
     * @param  array<string, string>  $placeholderMappings
     * @return array{
     *     label: ProductLabel,
     *     layout: array<string, mixed>,
     *     pages: list<list<array<string, mixed>>>,
     *     branch: Branch|null,
     * }
     */
    public function buildSheet(
        ProductLabel $label,
        array $items,
        int $skipCells = 0,
        ?Branch $branch = null,
        array $placeholderMappings = [],
    ): array {
        $branch ??= Branch::query()->orderBy('name')->first();

        $cells = [];
        foreach ($items as $item) {
            $quantity = max(1, (int) ($item['quantity'] ?? 1));

            for ($i = 0; $i < $quantity; $i++) {
                if (($item['type'] ?? 'product') === 'asset' && isset($item['asset'])) {
                    $cells[] = $this->renderLabelCell(
                        $label,
                        product: $item['asset']->product,
                        branch: $branch,
                        asset: $item['asset'],
                        placeholderMappings: $placeholderMappings,
                    );

                    continue;
                }

                $cells[] = $this->renderLabelCell(
                    $label,
                    product: $item['product'] ?? null,
                    branch: $branch,
                    placeholderMappings: $placeholderMappings,
                );
            }
        }

        $perPage = $label->cellsPerPage();
        $allCells = array_merge(array_fill(0, max(0, $skipCells), null), $cells);
        $pages = array_chunk($allCells, $perPage);

        if ($pages === []) {
            $pages = [[]];
        }

        return [
            'label' => $label,
            'layout' => $label->layoutArray(),
            'pages' => $pages,
            'branch' => $branch,
        ];
    }

    /**
     * @param  array<string, string>  $placeholderMappings
     * @return array<string, mixed>
     */
    public function renderLabelCell(
        ProductLabel $label,
        ?Product $product = null,
        ?Branch $branch = null,
        ?Asset $asset = null,
        array $placeholderMappings = [],
    ): array {
        $design = $label->design ?? ['version' => 1, 'elements' => []];
        $map = ($product !== null || $asset !== null)
            ? $this->placeholders->resolveMap($placeholderMappings, $product, $asset, $branch)
            : $this->placeholders->mapFromDesign($design);

        $elements = [];

        foreach ($design['elements'] ?? [] as $element) {
            $elements[] = $this->renderElement($element, $map, $product, $asset);
        }

        return [
            'width_mm' => (float) $label->label_width_mm,
            'height_mm' => (float) $label->label_height_mm,
            'elements' => $elements,
        ];
    }

    /**
     * @return array{
     *     label: ProductLabel,
     *     layout: array<string, mixed>,
     *     pages: list<list<array<string, mixed>>>,
     *     branch: Branch|null,
     * }
     */
    /**
     * Produtos reais do catálogo para a pré-visualização do modelo mostrar dados de verdade.
     *
     * @return Collection<int, Product>
     */
    public function previewSamples(ProductLabel $label): Collection
    {
        return Product::query()
            ->where('is_service', false)
            ->whereNotNull('sale_price')
            ->orderBy('name')
            ->limit($label->cellsPerPage())
            ->get();
    }

    /**
     * @param  Collection<int, Product>|null  $samples
     */
    public function buildPreviewSheet(ProductLabel $label, ?Collection $samples = null): array
    {
        $perPage = $label->cellsPerPage();
        $samples = $samples?->values();
        $branch = $samples === null || $samples->isEmpty() ? null : Branch::query()->orderBy('name')->first();

        $cells = $samples === null || $samples->isEmpty()
            ? array_fill(0, $perPage, $this->renderLabelCell($label))
            : array_map(
                fn (int $index): array => $this->renderLabelCell($label, $samples[$index % $samples->count()], $branch),
                range(0, $perPage - 1),
            );

        return [
            'label' => $label,
            'layout' => $label->layoutArray(),
            'pages' => [$cells],
            'branch' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, string>  $map
     * @return array<string, mixed>
     */
    private function renderElement(array $element, array $map, ?Product $product = null, ?Asset $asset = null): array
    {
        $type = $element['type'] ?? 'text';
        $rawContent = (string) ($element['content'] ?? '');
        $content = $this->withoutRepeatedCurrency($this->placeholders->resolve($rawContent, $map));
        $style = $element['style'] ?? [];

        $rendered = [
            'type' => $type,
            'x' => (float) ($element['x'] ?? 0),
            'y' => (float) ($element['y'] ?? 0),
            'w' => (float) ($element['w'] ?? 10),
            'h' => (float) ($element['h'] ?? 5),
            'style' => $style,
            'content' => $content,
        ];

        if ($type === 'barcode') {
            $symbology = (string) ($style['symbology'] ?? 'auto');
            $barcodeValue = $content;
            if ($barcodeValue === '' || preg_match('/\{\{[^}]+\}\}/', $barcodeValue)) {
                $barcodeValue = '7891234567890';
            }
            $rendered['barcode_svg'] = $this->barcodes->renderSvg($barcodeValue, $symbology);
            $rendered['show_text'] = (bool) ($style['showText'] ?? true);
        }

        if ($type === 'qr') {
            $qrValue = $content;
            if ($qrValue === '' || preg_match('/\{\{[^}]+\}\}/', $qrValue)) {
                $qrValue = 'https://gestaohub.local/preview';
            }
            $rendered['qr_svg'] = $this->qrCodes->renderSvg($qrValue);
        }

        if ($type === 'shape') {
            $rendered['shape'] = (string) ($style['shape'] ?? 'line');
        }

        if ($type === 'image') {
            $rendered['image_url'] = $this->resolveImageUrl($rawContent, $content, $product, $asset);
        }

        return $rendered;
    }

    private function resolveImageUrl(string $rawContent, string $resolvedContent, ?Product $product, ?Asset $asset = null): ?string
    {
        if ($resolvedContent !== '' && ! preg_match('/\{\{[^}]+\}\}/', $resolvedContent)) {
            return $resolvedContent;
        }

        $imageProduct = $product ?? $asset?->product;

        if ($imageProduct !== null && (str_contains($rawContent, '{{produto.imagem}}') || str_contains($rawContent, 'produto.imagem'))) {
            $imageProduct->loadMissing('attachments');
            $attachment = $imageProduct->attachments->first(fn ($item) => $item->is_image);

            return $attachment?->url;
        }

        return null;
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return list<array{type: string, product: Product, quantity: int}>
     */
    public function normalizeProductPrintItems(Collection $products, array $quantitiesById): array
    {
        $items = [];

        foreach ($products as $product) {
            $items[] = [
                'type' => 'product',
                'product' => $product,
                'quantity' => max(1, (int) ($quantitiesById[$product->id] ?? 1)),
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @return list<array{type: string, asset: Asset, quantity: int}>
     */
    public function normalizeAssetPrintItems(Collection $assets, array $quantitiesById = []): array
    {
        $items = [];

        foreach ($assets as $asset) {
            $items[] = [
                'type' => 'asset',
                'asset' => $asset,
                'quantity' => max(1, (int) ($quantitiesById[$asset->id] ?? 1)),
            ];
        }

        return $items;
    }

    /** @deprecated use normalizeProductPrintItems */
    public function normalizePrintItems(Collection $products, array $quantitiesById): array
    {
        return $this->normalizeProductPrintItems($products, $quantitiesById);
    }

    /**
     * `{{produto.preco}}` já vem como "R$ 12,00"; um "R$" escrito antes do campo não pode virar "R$ R$".
     */
    private function withoutRepeatedCurrency(string $content): string
    {
        return (string) preg_replace('/R\$\s*(?=R\$)/u', '', $content);
    }
}
