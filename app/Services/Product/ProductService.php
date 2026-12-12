<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Services\CustomField\CustomFieldService;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private readonly CustomFieldService $customFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $customFieldValues = $data['custom_fields'] ?? [];
            $variants = $data['variants'] ?? [];
            $suppliers = $data['suppliers'] ?? [];
            $bomItems = $data['bom_items'] ?? [];
            unset($data['custom_fields'], $data['variants'], $data['suppliers'], $data['bom_items']);

            $product = Product::query()->create($data);

            if (is_array($customFieldValues) && $customFieldValues !== []) {
                $this->customFields->saveValues('product', $product->id, $customFieldValues);
                $product->update(['custom_fields' => $customFieldValues]);
            }

            $this->syncVariants($product, $variants);
            $this->syncSuppliers($product, $suppliers);
            $this->syncBomItems($product, $bomItems);

            return $product->fresh(['variants', 'suppliers', 'bomItems']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $customFieldValues = $data['custom_fields'] ?? null;
            $variants = $data['variants'] ?? null;
            $suppliers = $data['suppliers'] ?? null;
            $bomItems = $data['bom_items'] ?? null;
            unset($data['custom_fields'], $data['variants'], $data['suppliers'], $data['bom_items']);

            $product->update($data);

            if (is_array($customFieldValues)) {
                $this->customFields->saveValues('product', $product->id, $customFieldValues);
                $product->update(['custom_fields' => $customFieldValues]);
            }

            if (is_array($variants)) {
                $this->syncVariants($product, $variants);
            }

            if (is_array($suppliers)) {
                $this->syncSuppliers($product, $suppliers);
            }

            if (is_array($bomItems)) {
                $this->syncBomItems($product, $bomItems);
            }

            return $product->fresh(['variants', 'suppliers', 'bomItems']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    protected function syncVariants(Product $product, array $variants): void
    {
        $product->variants()->delete();

        foreach ($variants as $variant) {
            if (empty($variant['name']) && empty($variant['sku'])) {
                continue;
            }

            $product->variants()->create([
                'sku' => $variant['sku'] ?? null,
                'name' => $variant['name'] ?? $variant['sku'],
                'sale_price' => $variant['sale_price'] ?? null,
                'active' => (bool) ($variant['active'] ?? true),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $suppliers
     */
    protected function syncSuppliers(Product $product, array $suppliers): void
    {
        $product->suppliers()->delete();

        foreach ($suppliers as $supplier) {
            if (empty($supplier['partner_id'])) {
                continue;
            }

            $product->suppliers()->create([
                'partner_id' => $supplier['partner_id'],
                'supplier_sku' => $supplier['supplier_sku'] ?? null,
                'cost_price' => $supplier['cost_price'] ?? null,
                'lead_time_days' => $supplier['lead_time_days'] ?? null,
                'is_primary' => (bool) ($supplier['is_primary'] ?? false),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $bomItems
     */
    protected function syncBomItems(Product $product, array $bomItems): void
    {
        $product->bomItems()->delete();

        foreach ($bomItems as $item) {
            if (empty($item['component_product_id'])) {
                continue;
            }

            $product->bomItems()->create([
                'component_product_id' => $item['component_product_id'],
                'quantity' => $item['quantity'] ?? 1,
                'unit' => $item['unit'] ?? null,
            ]);
        }
    }
}
