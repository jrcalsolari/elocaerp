<?php

namespace App\Ai\Tools\Products;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\Product;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteProductTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui produto. product_id via LookupProductsTool ou entities.product.id. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.delete')) {
            return $error;
        }

        $productId = (string) $request->string('product_id');

        if ($productId === '' || ! Str::isUuid($productId)) {
            $stored = $this->context->productEntity()['id'] ?? null;
            $productId = is_string($stored) ? $stored : '';
        }

        if ($productId === '' || ! Str::isUuid($productId)) {
            return $this->json(['error' => 'product_id inválido.']);
        }

        $product = Product::query()->catalogProducts()->find($productId);

        if (! $product) {
            return $this->json(['error' => 'Produto não encontrado.']);
        }

        try {
            app(EntityDeletionService::class)->delete($product);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'product_id' => $product->id,
            'name' => $product->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->string()->description('UUID do produto')->required(),
        ];
    }
}
