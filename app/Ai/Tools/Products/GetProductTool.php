<?php

namespace App\Ai\Tools\Products;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetProductTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega cadastro completo de um produto por product_id (UUID). '
            .'Use entities.product.id da conversa quando o usuário não citar outro produto.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.view')) {
            return $error;
        }

        $productId = (string) $request->string('product_id');

        if ($productId === '' || ! Str::isUuid($productId)) {
            $stored = $this->context->productEntity()['id'] ?? null;
            $productId = is_string($stored) ? $stored : '';
        }

        if ($productId === '' || ! Str::isUuid($productId)) {
            return $this->json(['error' => 'product_id inválido. Use LookupProductsTool.']);
        }

        $product = Product::query()
            ->catalogProducts()
            ->with(['category:id,name', 'defaultTaxGroup:id,name', 'ncm:id,code'])
            ->find($productId);

        if (! $product) {
            return $this->json(['error' => 'Produto não encontrado.']);
        }

        return $this->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'control_mode' => $product->control_mode?->value,
                'unit' => $product->unit,
                'sale_price' => $product->sale_price,
                'cost_price' => $product->cost_price,
                'status' => $product->status,
                'status_label' => StatusDefinitionJoin::labelFor(EntityType::Product, $product->status),
                'sale_enabled' => $product->sale_enabled,
                'rental_enabled' => $product->rental_enabled,
                'category' => $product->category?->name,
                'ncm' => $product->ncm?->code,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->string()->description('UUID do produto'),
        ];
    }
}
