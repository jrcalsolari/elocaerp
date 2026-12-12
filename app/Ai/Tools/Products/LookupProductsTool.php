<?php

namespace App\Ai\Tools\Products;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupProductsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca produtos por nome ou SKU. Retorna { count, products[] com id, name, sku, status }. '
            .'Use para resolver product_id antes de update/delete ou verificar duplicata de SKU.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $products = Product::query()
            ->catalogProducts()
            ->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            })
            ->limit(10)
            ->select(['products.id', 'products.name', 'products.sku', 'products.status', 'products.sale_price'])
            ->tap(fn ($query) => StatusDefinitionJoin::addLabelSelect($query, EntityType::Product))
            ->get();

        return $this->json([
            'count' => $products->count(),
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'status' => $product->status,
                'status_label' => $product->getAttribute('status_label') ?? $product->status,
                'sale_price' => $product->sale_price,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Nome ou SKU do produto')->required(),
        ];
    }
}
