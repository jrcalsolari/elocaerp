<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Warehouse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupWarehousesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca depósitos por código ou nome. Retorna { count, warehouses[] com id, code, name, branch_name }. '
            .'Use para resolver warehouse_id antes de update/delete ou verificar duplicata de código.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $code = strtoupper($search);

        $warehouses = Warehouse::query()
            ->with('branch:id,name')
            ->where(function ($builder) use ($search, $code) {
                $builder->where('code', $code)
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$code}%");
            })
            ->limit(10)
            ->get(['id', 'branch_id', 'code', 'name', 'active']);

        return $this->json([
            'count' => $warehouses->count(),
            'warehouses' => $warehouses->map(fn (Warehouse $warehouse) => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'active' => $warehouse->active,
                'branch_id' => $warehouse->branch_id,
                'branch_name' => $warehouse->branch?->name,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Código ou nome do depósito')->required(),
        ];
    }
}
