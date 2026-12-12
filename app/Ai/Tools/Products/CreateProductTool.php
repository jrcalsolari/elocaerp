<?php

namespace App\Ai\Tools\Products;

use App\Ai\Support\ProductLookupResolver;
use App\Ai\Support\ProductPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Product;
use App\Services\Product\ProductService;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateProductTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly ProductPayloadValidator $validator,
        private readonly ProductLookupResolver $lookupResolver,
        private readonly ProductService $productService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra produto novo. Consulte GetProductSchemaTool. '
            .'LookupProductsTool(sku) detecta duplicata. Payload válido gera preview; confirmação na UI.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->mustExecuteImmediately($request)) {
            return null;
        }

        return $this->approvalRequirement ?? Approval::required();
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.create')) {
            return $error;
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
            ]);
        }

        $payload = $resolved['payload'];

        if ($blocker = $this->duplicateSkuBlocker($payload)) {
            return $this->json($blocker);
        }

        $validation = $this->validator->validateForCreate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $product = $this->productService->create($validation['payload']);

        return $this->json([
            'success' => true,
            'product_id' => $product->id,
            'name' => $product->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'product_id' => $product->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do produto')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('products.create')) {
            return true;
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return true;
        }

        if ($this->duplicateSkuBlocker($resolved['payload']) !== null) {
            return true;
        }

        return ! $this->validator->validateForCreate($resolved['payload'])['valid'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function duplicateSkuBlocker(array $payload): ?array
    {
        $sku = trim((string) ($payload['sku'] ?? ''));

        if ($sku === '') {
            return null;
        }

        $normalized = UniqueKeyNormalizer::normalizeSku($sku);
        $existing = Product::query()->where('sku_key', $normalized)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe produto com este SKU.',
            'existing_product_id' => $existing->id,
            'existing_product_name' => $existing->name,
            'suggestion' => 'Use UpdateProductTool para alterar o cadastro existente.',
        ];
    }
}
