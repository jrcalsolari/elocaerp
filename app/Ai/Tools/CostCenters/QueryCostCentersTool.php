<?php

namespace App\Ai\Tools\CostCenters;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\CostCenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryCostCentersTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista centros de custo cadastrados. Use antes de criar para evitar código duplicado.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.cost_centers.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = CostCenter::query()->orderBy('code');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $centers = $query->limit(25)->get(['id', 'code', 'name', 'active']);

        return $this->json([
            'total' => $centers->count(),
            'cost_centers' => $centers->map(fn (CostCenter $center) => [
                'id' => $center->id,
                'code' => $center->code,
                'name' => $center->name,
                'active' => (bool) $center->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por código ou nome'),
        ];
    }
}
