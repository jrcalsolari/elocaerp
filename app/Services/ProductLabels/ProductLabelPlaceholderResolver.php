<?php

namespace App\Services\ProductLabels;

use App\Enums\AssetStatus;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Support\Carbon;

class ProductLabelPlaceholderResolver
{
    /**
     * @param  array<string, mixed>|null  $design
     * @return list<string>
     */
    public function extractTokensFromDesign(?array $design): array
    {
        $tokens = [];

        foreach ($design['elements'] ?? [] as $element) {
            foreach ($this->extractTokensFromString((string) ($element['content'] ?? '')) as $token) {
                $tokens[$token] = true;
            }
        }

        return array_keys($tokens);
    }

    /**
     * @return list<string>
     */
    public function extractTokensFromString(string $content): array
    {
        if ($content === '') {
            return [];
        }

        preg_match_all('/\{\{[^}]+\}\}/', $content, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /**
     * @param  array<string, mixed>|null  $design
     * @return array<string, string>
     */
    public function mapFromDesign(?array $design): array
    {
        return [];
    }

    /**
     * @param  array<string, string>  $fieldMappings  token => field path (produto.nome)
     * @return array<string, string> token => resolved value
     */
    public function buildRuntimeMap(
        array $fieldMappings,
        ?Product $product = null,
        ?Asset $asset = null,
        ?Branch $branch = null,
    ): array {
        $values = $this->fieldValues($product, $asset, $branch);
        $map = [];

        foreach ($fieldMappings as $token => $fieldPath) {
            if (! is_string($token) || ! is_string($fieldPath) || $fieldPath === '') {
                continue;
            }

            $map[$token] = $values[$fieldPath] ?? '';
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $fieldMappings
     * @return array<string, string>
     */
    public function resolveMap(
        array $fieldMappings,
        ?Product $product = null,
        ?Asset $asset = null,
        ?Branch $branch = null,
    ): array {
        $direct = [];

        if ($asset !== null) {
            $asset->loadMissing(['product.category', 'product.ncm', 'product.attachments', 'warehouse', 'branch']);
            $branch ??= $asset->branch;
            $direct = array_merge(
                $this->forProduct($asset->product, $branch),
                $this->forAsset($asset, $branch),
            );
        } elseif ($product !== null) {
            $direct = $this->forProduct($product, $branch);
        }

        return array_merge($direct, $this->buildRuntimeMap($fieldMappings, $product, $asset, $branch));
    }

    /**
     * @return array<string, string>
     */
    public function forProduct(Product $product, ?Branch $branch = null): array
    {
        if ($product->exists) {
            $product->loadMissing(['category', 'ncm', 'attachments']);
        }

        $values = $this->fieldValues($product, null, $branch);
        $map = [];

        foreach ($values as $path => $value) {
            if (str_starts_with($path, 'produto.') || str_starts_with($path, 'filial.') || str_starts_with($path, 'data.')) {
                $map['{{'.$path.'}}'] = $value;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    public function forAsset(Asset $asset, ?Branch $branch = null): array
    {
        if ($asset->exists) {
            $asset->loadMissing(['product', 'warehouse', 'branch']);
        }
        $branch ??= $asset->branch;

        $values = $this->fieldValues($asset->product, $asset, $branch);
        $map = [];

        foreach ($values as $path => $value) {
            if (str_starts_with($path, 'bem.') || str_starts_with($path, 'produto.') || str_starts_with($path, 'filial.') || str_starts_with($path, 'data.')) {
                $map['{{'.$path.'}}'] = $value;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private function fieldValues(?Product $product, ?Asset $asset = null, ?Branch $branch = null): array
    {
        if ($product !== null && $product->exists) {
            $product->loadMissing(['category', 'ncm', 'attachments']);
        }

        if ($asset !== null && $asset->exists) {
            $asset->loadMissing(['warehouse', 'branch', 'product.category', 'product.ncm', 'product.attachments']);
            $product ??= $asset->product;
            $branch ??= $asset->branch;
        } elseif ($product !== null && $product->exists) {
            // already loaded above
        }

        $price = $product?->sale_price !== null
            ? 'R$ '.number_format((float) $product->sale_price, 2, ',', '.')
            : '';

        $status = $asset?->status;
        $statusKey = $status instanceof AssetStatus ? $status->value : (is_string($status) ? $status : '');
        $registeredLabel = $statusKey === '' ? null : StatusDefinitionJoin::labelFor(EntityType::Asset, $statusKey);
        $statusLabel = $registeredLabel !== null && $registeredLabel !== $statusKey
            ? $registeredLabel
            : ($statusKey === '' ? '' : (AssetStatus::tryFrom($statusKey)?->label() ?? $statusKey));

        $base = [
            'produto.nome' => (string) ($product?->name ?? ''),
            'produto.sku' => (string) ($product?->sku ?? ''),
            'produto.gtin' => (string) ($product?->gtin ?? $product?->sku ?? ''),
            'produto.preco' => $price,
            'produto.unidade' => (string) ($product?->unit ?? ''),
            'produto.ncm' => (string) ($product?->ncm?->code ?? ''),
            'produto.categoria' => (string) ($product?->category?->name ?? ''),
            'produto.imagem' => $product ? $this->firstProductImageUrl($product) : '',
            'bem.serial' => (string) ($asset?->serial_number ?? ''),
            'bem.patrimonio' => (string) ($asset?->asset_tag ?? ''),
            'bem.status' => $statusLabel,
            'bem.deposito' => (string) ($asset?->warehouse?->name ?? ''),
            'filial.nome' => (string) ($branch?->trade_name ?: $branch?->name ?: ''),
            'filial.documento' => (string) ($branch?->document ?? ''),
            'filial.logo' => '',
            'data.hoje' => Carbon::now()->format('d/m/Y'),
        ];

        return $this->appendCustomFields(
            $this->appendCustomFields($base, $product?->custom_fields, 'produto.custom.'),
            $asset?->custom_fields,
            'bem.custom.',
        );
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, mixed>|null  $customFields
     * @return array<string, string>
     */
    private function appendCustomFields(array $values, ?array $customFields, string $prefix): array
    {
        if (! is_array($customFields)) {
            return $values;
        }

        foreach ($customFields as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $values[$prefix.$key] = $this->formatCustomFieldValue($value);
        }

        return $values;
    }

    private function formatCustomFieldValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if (is_array($value)) {
            if (array_key_exists('raw', $value)) {
                return $this->formatCustomFieldValue($value['raw']);
            }

            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return (string) $value;
    }

    public function resolve(string $content, array $placeholders): string
    {
        if ($content === '') {
            return '';
        }

        return str_replace(array_keys($placeholders), array_values($placeholders), $content);
    }

    private function firstProductImageUrl(Product $product): string
    {
        if (! $product->exists) {
            return '';
        }

        $product->loadMissing('attachments');
        $attachment = $product->attachments->first(fn ($item) => $item->is_image);

        return (string) ($attachment?->url ?? '');
    }
}
