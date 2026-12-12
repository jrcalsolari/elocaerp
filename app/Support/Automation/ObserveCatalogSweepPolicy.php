<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;

final class ObserveCatalogSweepPolicy
{
    public static function shouldBypassModel(
        Agent $agent,
        ?CatalogAgentFactResult $facts,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
    ): bool {
        if ($facts === null || ! filled($agent->catalog_key)) {
            return false;
        }

        if ($agent->autonomy !== AgentAutonomy::Observe) {
            return false;
        }

        if ($document !== null || $financialTitle !== null || $fiscalDocument !== null) {
            return false;
        }

        return true;
    }

    /**
     * @return array{summary: string, steps: list<string>}
     */
    public static function deliver(CatalogAgentFactResult $facts): array
    {
        return [
            'summary' => CatalogAgentSummaryGuard::apply($facts->summaryText, $facts),
            'steps' => ['Varredura entregue por consulta determinística (autonomia Só apontar).'],
        ];
    }
}
