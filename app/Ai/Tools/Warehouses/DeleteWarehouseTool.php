<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\Warehouse;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteWarehouseTool implements Approvable, Tool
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
        return 'Exclui depósito. warehouse_id via LookupWarehousesTool ou entities.warehouse.id. Bloqueado se houver saldo/movimentação. Confirmação na UI.';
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
        if ($error = $this->checkPermission('settings.warehouses.delete')) {
            return $error;
        }

        $warehouseId = (string) $request->string('warehouse_id');

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            $stored = $this->context->warehouseEntity()['id'] ?? null;
            $warehouseId = is_string($stored) ? $stored : '';
        }

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            return $this->json(['error' => 'warehouse_id inválido.']);
        }

        $warehouse = Warehouse::query()->find($warehouseId);

        if (! $warehouse) {
            return $this->json(['error' => 'Depósito não encontrado.']);
        }

        $name = $warehouse->name;
        $code = $warehouse->code;

        try {
            app(EntityDeletionService::class)->delete($warehouse);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'warehouse_id' => $warehouseId,
            'name' => $name,
            'code' => $code,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse_id' => $schema->string()->description('UUID do depósito')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('settings.warehouses.delete')) {
            return true;
        }

        $warehouseId = (string) $request->string('warehouse_id');

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            $stored = $this->context->warehouseEntity()['id'] ?? null;
            $warehouseId = is_string($stored) ? $stored : '';
        }

        return ! Warehouse::query()->find($warehouseId);
    }
}
