<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTodayAgendaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Agenda operacional do dia atual: títulos a receber/pagar com vencimento hoje (count + total), locações vencendo em 7 dias, O.S. com prazo hoje, chamados com SLA em risco. '
            .'Use para "o que tenho para hoje?", "resumo do dia", perguntas combinadas financeiro+operação. '
            .'Retorno: { date, receivable_due_today, payable_due_today, rentals_expiring_7_days, service_orders_due_today, tickets_sla_at_risk }. '
            .'Para detalhes de títulos use QueryFinancialTitlesTool ou drilldown receivable_due_today.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->todayAgenda());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
