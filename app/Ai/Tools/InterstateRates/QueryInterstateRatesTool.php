<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FiscalInterstateRate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryInterstateRatesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta alíquotas interestaduais do catálogo central CONFAZ.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.interstate_rates.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = FiscalInterstateRate::query();

        if ($search !== '') {
            $query->search($search);
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        $total = (clone $query)->count();

        $rates = $query
            ->orderBy('origin_state')
            ->orderBy('dest_state')
            ->limit($limit)
            ->get(['id', 'origin_state', 'dest_state', 'rate_percent', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $rates->count(),
            'interstate_rates' => $rates->map(fn (FiscalInterstateRate $rate) => [
                'id' => $rate->id,
                'origin_state' => $rate->origin_state,
                'dest_state' => $rate->dest_state,
                'rate_percent' => $rate->rate_percent,
                'active' => $rate->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Termo de busca (UF origem/destino)'),
            'active_only' => $schema->boolean()->description('Somente alíquotas ativas'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
