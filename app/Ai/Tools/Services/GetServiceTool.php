<?php

namespace App\Ai\Tools\Services;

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

class GetServiceTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega cadastro completo de um serviço por service_id (UUID). '
            .'Use entities.service.id da conversa quando o usuário não citar outro serviço.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.view')) {
            return $error;
        }

        $serviceId = (string) $request->string('service_id');

        if ($serviceId === '' || ! Str::isUuid($serviceId)) {
            $stored = $this->context->serviceEntity()['id'] ?? null;
            $serviceId = is_string($stored) ? $stored : '';
        }

        if ($serviceId === '' || ! Str::isUuid($serviceId)) {
            return $this->json(['error' => 'service_id inválido. Use LookupServicesTool.']);
        }

        $service = Product::query()
            ->catalogServices()
            ->with(['category:id,name', 'serviceActivity:id,service_code,description'])
            ->find($serviceId);

        if (! $service) {
            return $this->json(['error' => 'Serviço não encontrado.']);
        }

        return $this->json([
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'sku' => $service->sku,
                'unit' => $service->unit,
                'sale_price' => $service->sale_price,
                'cost_price' => $service->cost_price,
                'status' => $service->status,
                'status_label' => StatusDefinitionJoin::labelFor(EntityType::Product, $service->status),
                'description' => $service->description,
                'category' => $service->category?->name,
                'service_activity' => $service->serviceActivity?->description,
                'service_activity_code' => $service->serviceActivity?->service_code,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->string()->description('UUID do serviço'),
        ];
    }
}
