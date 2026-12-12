<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetStockSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Indicadores resumidos de estoque: saldo zerado/negativo, produtos com reserva, movimentações na semana. '
            .'Requer permissão stock.view. '
            .'Use para perguntas sobre saldo, disponibilidade, movimentação — NÃO sobre produtos vendidos (GetTopSellingProductsTool). '
            .'Retorno: { tab_id: estoque, widgets[] }. Detalhamento em lista: scopes stock_zero, stock_reserved, stock_movements_week.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('estoque'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
