<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetRentalsSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Indicadores de locações: ativas, vencendo, parcialmente enviadas/retornadas, etc. '
            .'Use para perguntas sobre contratos de locação em andamento — distinto de vendas e faturamento. '
            .'Retorno: { tab_id: locacoes, widgets[] }. Detalhamento em lista: active_rentals, rentals_expiring, etc.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('locacoes'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
