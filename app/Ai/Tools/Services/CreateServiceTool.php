<?php

namespace App\Ai\Tools\Services;

use App\Ai\Support\ServiceLookupResolver;
use App\Ai\Support\ServicePayloadValidator;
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

class CreateServiceTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly ServicePayloadValidator $validator,
        private readonly ServiceLookupResolver $lookupResolver,
        private readonly ProductService $productService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra serviço novo. Consulte GetServiceSchemaTool. '
            .'LookupServicesTool(sku) detecta duplicata. Payload válido gera preview; confirmação na UI.';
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
        if ($error = $this->checkPermission('services.create')) {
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

        $service = $this->productService->create($validation['payload']);

        return $this->json([
            'success' => true,
            'service_id' => $service->id,
            'product_id' => $service->id,
            'name' => $service->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'service_id' => $service->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do serviço')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('services.create')) {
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
        $existing = Product::query()->catalogServices()->where('sku_key', $normalized)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe serviço com este código.',
            'existing_service_id' => $existing->id,
            'existing_service_name' => $existing->name,
            'suggestion' => 'Use UpdateServiceTool para alterar o cadastro existente.',
        ];
    }
}
