<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTicketStatsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Indicadores de chamados/atendimentos: abertos, resolvidos, SLA em risco, etc. '
            .'Requer permissão tickets.view. '
            .'Use para estatísticas de helpdesk/chamados. Para média de atraso SLA use GetCockpitDrilldownTool com scope tickets_sla_risk (campo summary). '
            .'Retorno: { tab_id: atendimentos, widgets[] }.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('tickets.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('atendimentos'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
