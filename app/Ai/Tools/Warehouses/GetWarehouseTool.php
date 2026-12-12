<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Warehouse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetWarehouseTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega cadastro completo de um depósito por warehouse_id (UUID). '
            .'Use entities.warehouse.id da conversa quando o usuário não citar outro depósito.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        $warehouseId = (string) $request->string('warehouse_id');

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            $stored = $this->context->warehouseEntity()['id'] ?? null;
            $warehouseId = is_string($stored) ? $stored : '';
        }

        if ($warehouseId === '' || ! Str::isUuid($warehouseId)) {
            return $this->json(['error' => 'warehouse_id inválido. Use LookupWarehousesTool.']);
        }

        $warehouse = Warehouse::query()->with('branch:id,name')->find($warehouseId);

        if (! $warehouse) {
            return $this->json(['error' => 'Depósito não encontrado.']);
        }

        return $this->json([
            'warehouse' => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'active' => $warehouse->active,
                'branch_id' => $warehouse->branch_id,
                'branch_name' => $warehouse->branch?->name,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse_id' => $schema->string()->description('UUID do depósito'),
        ];
    }
}
