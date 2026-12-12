<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PriceTable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryPriceTablesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista tabelas de preço do tenant. Use antes de criar duplicata.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.price_tables.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = PriceTable::query()->orderBy('name');

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $tables = $query->limit(25)->get(['id', 'name', 'purpose', 'active', 'is_default']);

        return $this->json([
            'total' => $tables->count(),
            'price_tables' => $tables->map(fn (PriceTable $table) => [
                'id' => $table->id,
                'name' => $table->name,
                'purpose' => $table->purpose->value,
                'active' => (bool) $table->active,
                'is_default' => (bool) $table->is_default,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome'),
        ];
    }
}
