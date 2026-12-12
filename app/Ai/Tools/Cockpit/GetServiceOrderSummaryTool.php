<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetServiceOrderSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Indicadores de ordens de serviço: atrasadas, para hoje, amanhã, futuras, por prioridade. '
            .'Use para "quantas O.S. atrasadas?", "O.S. de hoje". Retorno: { tab_id: os, widgets[] }. '
            .'Detalhamento em lista: os_overdue, os_today, os_tomorrow, os_future, os_priority_*.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('os'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
