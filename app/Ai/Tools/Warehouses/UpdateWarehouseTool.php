<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\WarehouseLookupResolver;
use App\Ai\Support\WarehousePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Warehouse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateWarehouseTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly WarehousePayloadValidator $validator,
        private readonly WarehouseLookupResolver $lookupResolver,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza depósito existente. warehouse_id via LookupWarehousesTool ou entities.warehouse.id.';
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
        if ($error = $this->checkPermission('settings.warehouses.update')) {
            return $error;
        }

        $warehouseId = (string) $request->string('warehouse_id');

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            $stored = $this->context->warehouseEntity()['id'] ?? null;
            $warehouseId = is_string($stored) ? $stored : '';
        }

        $warehouse = Warehouse::query()->find($warehouseId);

        if (! $warehouse) {
            return $this->json(['error' => 'Depósito não encontrado.']);
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
            ]);
        }

        $validation = $this->validator->validateForUpdate($warehouse, $resolved['payload']);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $warehouse->update($validation['payload']);
        $warehouse->refresh();

        return $this->json([
            'success' => true,
            'warehouse_id' => $warehouse->id,
            'name' => $warehouse->name,
            'code' => $warehouse->code,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'warehouse_id' => $warehouse->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse_id' => $schema->string()->description('UUID do depósito'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('settings.warehouses.update')) {
            return true;
        }

        $warehouseId = (string) $request->string('warehouse_id');

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            $stored = $this->context->warehouseEntity()['id'] ?? null;
            $warehouseId = is_string($stored) ? $stored : '';
        }

        $warehouse = Warehouse::query()->find($warehouseId);

        if (! $warehouse) {
            return true;
        }

        $resolved = $this->lookupResolver->resolve($request->array('payload'));

        if ($resolved['unresolved'] !== []) {
            return true;
        }

        return ! $this->validator->validateForUpdate($warehouse, $resolved['payload'])['valid'];
    }
}
