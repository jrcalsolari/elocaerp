<?php

namespace App\Ai\Tools\FinancialSettlements;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FinancialSettlement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QuerySettlementsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista baixas registradas com filtros opcionais.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.settlements.view')) {
            return $error;
        }

        $query = FinancialSettlement::query()->with([
            'title:id,description,type',
            'title.partner:id,name',
            'reversal',
        ]);

        if ($request->has('reversed_only')) {
            if ($request->boolean('reversed_only')) {
                $query->whereHas('reversal');
            } else {
                $query->whereDoesntHave('reversal');
            }
        }

        $limit = min(50, max(1, (int) $request->integer('limit', 20)));
        $total = (clone $query)->count();

        $items = $query
            ->orderByDesc('settled_at')
            ->limit($limit)
            ->get()
            ->map(fn ($settlement) => [
                'id' => $settlement->id,
                'amount' => (float) $settlement->amount,
                'settled_at' => $settlement->settled_at?->format('Y-m-d'),
                'title_description' => $settlement->title?->description,
                'title_type' => $settlement->title?->type?->value,
                'partner_name' => $settlement->title?->partner?->name,
                'reversed' => $settlement->reversal !== null,
            ])
            ->values()
            ->all();

        return $this->json([
            'total' => $total,
            'items' => $items,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reversed_only' => $schema->boolean()->description('Filtrar estornadas (true) ou ativas (false)'),
            'limit' => $schema->integer(),
        ];
    }
}
