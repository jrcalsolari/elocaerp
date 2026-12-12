<?php

namespace App\Support\Export;

use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Partner;
use App\Models\Product;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\ProductTqlFields;

final class CommercialLineListExportColumns
{
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function definitions(): array
    {
        $columns = self::baseLineColumns();
        $columns = self::mergeUnique($columns, self::documentColumns());
        $columns = self::mergeUnique($columns, self::productColumns());
        $columns = self::mergeUnique($columns, self::customerColumns());

        return $columns;
    }

    /**
     * @param  list<string>  $selectedKeys
     * @return array<string, string>
     */
    public static function mapRow(CommercialDocumentItem $item, array $selectedKeys): array
    {
        $document = $item->document;
        $product = $item->product;
        $customer = self::customerPartner($document);
        $full = self::buildFullRow($item, $document, $product, $customer);

        $row = [];
        foreach ($selectedKeys as $key) {
            $row[$key] = $full[$key] ?? '';
        }

        return $row;
    }

    /**
     * @return array<string, string>
     */
    private static function buildFullRow(
        CommercialDocumentItem $item,
        ?CommercialDocument $document,
        ?Product $product,
        ?Partner $customer,
    ): array {
        $docLabels = CommercialDocumentTqlFields::labels();
        $productLabels = ProductTqlFields::labels();

        $row = [
            'branch' => (string) ($document?->branch?->name ?? ''),
            'document_number' => (string) ($document?->number ?? ''),
            'customer' => (string) ($customer?->name ?? ''),
            'product' => (string) ($item->description ?: $product?->name ?? ''),
            'sku' => (string) ($product?->sku ?? ''),
            'category' => (string) ($product?->category?->name ?? ''),
            'issue_date' => $document?->issue_date?->format('d/m/Y') ?? '',
            'quantity' => number_format((float) $item->quantity, 4, ',', '.'),
            'unit_price' => number_format((float) $item->unit_price, 2, ',', '.'),
            'total' => number_format((float) $item->total, 2, ',', '.'),
            'status' => (string) ($document?->status ?? ''),
            'item_description' => (string) ($item->description ?? ''),
            'item_discount' => number_format((float) $item->discount, 2, ',', '.'),
            'doc_subtotal' => number_format((float) ($document?->subtotal ?? 0), 2, ',', '.'),
            'doc_discount' => number_format((float) ($document?->discount ?? 0), 2, ',', '.'),
            'doc_total' => number_format((float) ($document?->total ?? 0), 2, ',', '.'),
            'doc_start_date' => $document?->start_date?->format('d/m/Y') ?? '',
            'doc_end_date' => $document?->end_date?->format('d/m/Y') ?? '',
            'doc_notes' => (string) ($document?->notes ?? ''),
            'doc_warehouse' => (string) ($document?->warehouse?->name ?? ''),
            'doc_sales_channel' => (string) ($document?->salesChannel?->name ?? ''),
            'product_unit' => (string) ($product?->unit ?? ''),
            'product_sale_price' => $product?->sale_price !== null
                ? number_format((float) $product->sale_price, 2, ',', '.')
                : '',
            'product_cost_price' => $product?->cost_price !== null
                ? number_format((float) $product->cost_price, 2, ',', '.')
                : '',
            'product_status' => (string) ($product?->status ?? ''),
        ];

        foreach ($docLabels as $key => $label) {
            $prefixed = 'doc_'.$key;
            if (isset($row[$prefixed])) {
                continue;
            }
            $row[$prefixed] = match ($key) {
                'number' => (string) ($document?->number ?? ''),
                'status' => (string) ($document?->status ?? ''),
                'branch' => (string) ($document?->branch?->name ?? ''),
                'subtotal', 'discount', 'total' => number_format((float) ($document?->getAttribute($key) ?? 0), 2, ',', '.'),
                'issue_date', 'start_date', 'end_date', 'valid_until' => $document?->getAttribute($key)?->format('d/m/Y') ?? '',
                'sales_channel' => (string) ($document?->salesChannel?->name ?? ''),
                'notes' => (string) ($document?->notes ?? ''),
                default => (string) ($document?->getAttribute($key) ?? ''),
            };
        }

        foreach ($productLabels as $key => $label) {
            $prefixed = 'product_'.$key;
            if (isset($row[$prefixed])) {
                continue;
            }
            $row[$prefixed] = match ($key) {
                'category' => (string) ($product?->category?->name ?? ''),
                'sale_price', 'cost_price' => $product?->getAttribute($key) !== null
                    ? number_format((float) $product->getAttribute($key), 2, ',', '.')
                    : '',
                default => (string) ($product?->getAttribute($key) ?? ''),
            };
        }

        if ($customer !== null) {
            $partnerKeys = array_column(PartnerListExportColumns::definitions(), 'key');
            $partnerRow = PartnerListExportColumns::mapRow($customer, $partnerKeys);
            foreach ($partnerRow as $key => $value) {
                $row['customer_'.$key] = $value;
            }
        }

        return $row;
    }

    private static function customerPartner(?CommercialDocument $document): ?Partner
    {
        if ($document === null) {
            return null;
        }

        $party = $document->parties->firstWhere('role', 'customer')
            ?? $document->parties->firstWhere('role', 'client');

        return $party?->partner;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function baseLineColumns(): array
    {
        return [
            ['key' => 'branch', 'label' => 'Loja', 'default' => true],
            ['key' => 'document_number', 'label' => 'Nº documento', 'default' => true],
            ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
            ['key' => 'product', 'label' => 'Produto/Serviço', 'default' => true],
            ['key' => 'sku', 'label' => 'Código', 'default' => true],
            ['key' => 'category', 'label' => 'Grupo'],
            ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
            ['key' => 'quantity', 'label' => 'Quantidade', 'default' => true],
            ['key' => 'unit_price', 'label' => 'Preço unit.'],
            ['key' => 'total', 'label' => 'Total', 'default' => true],
            ['key' => 'status', 'label' => 'Situação'],
            ['key' => 'item_description', 'label' => 'Descrição item'],
            ['key' => 'item_discount', 'label' => 'Desconto item'],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function documentColumns(): array
    {
        $labels = CommercialDocumentTqlFields::labels();
        $columns = [];
        foreach ($labels as $key => $label) {
            $columns[] = [
                'key' => 'doc_'.$key,
                'label' => 'Doc. — '.$label,
            ];
        }

        $columns[] = ['key' => 'doc_warehouse', 'label' => 'Doc. — Depósito'];
        $columns[] = ['key' => 'doc_sales_channel', 'label' => 'Doc. — Canal'];

        return $columns;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function productColumns(): array
    {
        $labels = ProductTqlFields::labels();
        $columns = [];
        foreach ($labels as $key => $label) {
            $columns[] = [
                'key' => 'product_'.$key,
                'label' => 'Produto — '.$label,
            ];
        }

        return $columns;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function customerColumns(): array
    {
        $columns = [];
        foreach (PartnerListExportColumns::definitions() as $column) {
            $columns[] = [
                'key' => 'customer_'.$column['key'],
                'label' => 'Cliente — '.$column['label'],
            ];
        }

        return $columns;
    }

    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $base
     * @param  array<int, array{key: string, label: string, default?: bool}>  $extra
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function mergeUnique(array $base, array $extra): array
    {
        $keys = collect($base)->pluck('key')->flip();

        foreach ($extra as $column) {
            if (! $keys->has($column['key'])) {
                $base[] = $column;
                $keys->put($column['key'], true);
            }
        }

        return $base;
    }
}
