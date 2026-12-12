<?php

namespace App\Ai\Tools\Products;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ProductLookupResolver;
use App\Ai\Support\ProductPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Product;
use App\Services\Product\ProductService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateProductTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductPayloadValidator $validator,
        private readonly ProductLookupResolver $lookupResolver,
        private readonly ProductService $productService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza produto existente. product_id via LookupProductsTool ou entities.product.id.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.update')) {
            return $error;
        }

        $productId = (string) $request->string('product_id');

        if ($productId === '' || ! Str::isUuid($productId)) {
            $stored = $this->context->productEntity()['id'] ?? null;
            $productId = is_string($stored) ? $stored : '';
        }

        $product = Product::query()->catalogProducts()->find($productId);

        if (! $product) {
            return $this->json(['error' => 'Produto não encontrado.']);
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
            ]);
        }

        $validation = $this->validator->validateForUpdate($resolved['payload']);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $updated = $this->productService->update($product, $validation['payload']);

        return $this->json([
            'success' => true,
            'product_id' => $updated->id,
            'name' => $updated->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'product_id' => $updated->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->string()->description('UUID do produto'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }
}
