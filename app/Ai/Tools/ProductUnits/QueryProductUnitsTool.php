<?php

namespace App\Ai\Tools\ProductUnits;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ProductUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryProductUnitsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista unidades cadastradas. Use antes de criar para evitar código duplicado.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_units.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = ProductUnit::query()->orderBy('code');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $units = $query->limit(25)->get(['id', 'code', 'name', 'active']);

        return $this->json([
            'total' => $units->count(),
            'units' => $units->map(fn (ProductUnit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'active' => (bool) $unit->active,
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
