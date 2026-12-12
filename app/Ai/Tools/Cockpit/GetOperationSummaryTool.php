<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetOperationSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Indicadores operacionais: envios abertos, retornos abertos, vistorias pendentes. '
            .'Use para logística de locação (expedição/retorno). Retorno: { tab_id: operacao, widgets[] }. '
            .'Detalhamento em lista: open_shipments, open_returns, pending_inspections.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('operacao'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
