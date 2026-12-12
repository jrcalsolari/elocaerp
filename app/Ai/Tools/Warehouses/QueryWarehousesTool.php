<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Warehouse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryWarehousesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta o cadastro de depósitos do tenant. '
            .'OBRIGATÓRIO para "quantos depósitos existem?", "depósitos ativos", "listar depósitos". '
            .'Nunca invente o total — sempre chame esta tool. '
            .'Requer permissão stock.view.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $branchId = trim((string) $request->string('branch_id'));
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = Warehouse::query()->with('branch:id,name');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        if ($branchId !== '') {
            $query->where('branch_id', $branchId);
        }

        $total = (clone $query)->count();

        $warehouses = $query
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'branch_id', 'code', 'name', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $warehouses->count(),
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
            'search' => $schema->string()->description('Termo de busca (código ou nome)'),
            'active_only' => $schema->boolean()->description('Somente depósitos ativos'),
            'branch_id' => $schema->string()->description('Filtrar por UUID da filial'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
