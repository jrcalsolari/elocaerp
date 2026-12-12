<?php

namespace App\Ai\Tools\Services;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ServiceLookupResolver;
use App\Ai\Support\ServicePayloadValidator;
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

class UpdateServiceTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ServicePayloadValidator $validator,
        private readonly ServiceLookupResolver $lookupResolver,
        private readonly ProductService $productService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza serviço existente. service_id via LookupServicesTool ou entities.service.id.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.update')) {
            return $error;
        }

        $serviceId = (string) $request->string('service_id');

        if ($serviceId === '' || ! Str::isUuid($serviceId)) {
            $stored = $this->context->serviceEntity()['id'] ?? null;
            $serviceId = is_string($stored) ? $stored : '';
        }

        $service = Product::query()->catalogServices()->find($serviceId);

        if (! $service) {
            return $this->json(['error' => 'Serviço não encontrado.']);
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

        $updated = $this->productService->update($service, $validation['payload']);

        return $this->json([
            'success' => true,
            'service_id' => $updated->id,
            'product_id' => $updated->id,
            'name' => $updated->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'service_id' => $updated->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->string()->description('UUID do serviço'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }
}
