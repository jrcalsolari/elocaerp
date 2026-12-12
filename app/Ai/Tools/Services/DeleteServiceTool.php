<?php

namespace App\Ai\Tools\Services;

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

class DeleteServiceTool implements Approvable, Tool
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
        return 'Exclui serviço. service_id via LookupServicesTool ou entities.service.id. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.delete')) {
            return $error;
        }

        $serviceId = (string) $request->string('service_id');

        if ($serviceId === '' || ! Str::isUuid($serviceId)) {
            $stored = $this->context->serviceEntity()['id'] ?? null;
            $serviceId = is_string($stored) ? $stored : '';
        }

        if ($serviceId === '' || ! Str::isUuid($serviceId)) {
            return $this->json(['error' => 'service_id inválido.']);
        }

        $service = Product::query()->catalogServices()->find($serviceId);

        if (! $service) {
            return $this->json(['error' => 'Serviço não encontrado.']);
        }

        try {
            app(EntityDeletionService::class)->delete($service);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'service_id' => $service->id,
            'name' => $service->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->string()->description('UUID do serviço')->required(),
        ];
    }
}
