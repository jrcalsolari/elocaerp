<?php

namespace App\Ai\Tools\FinancialSettlements;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FinancialSettlement;
use App\Services\Financial\SettlementSummaryService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSettlementSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly SettlementSummaryService $summaryService,
    ) {}

    public function description(): Stringable|string
    {
        return 'Totais dos cards da tela de baixas (total, recebimentos, pagamentos, estornadas).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.settlements.view')) {
            return $error;
        }

        $query = FinancialSettlement::query();
        $summary = $this->summaryService->summarize(clone $query);
        $summary['trends'] = $this->summaryService->trends(clone $query);

        return $this->json(['summary' => $summary]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
