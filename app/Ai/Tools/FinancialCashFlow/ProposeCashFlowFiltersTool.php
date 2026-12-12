<?php

namespace App\Ai\Tools\FinancialCashFlow;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeCashFlowFiltersTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Aplica filtros na tela de fluxo de caixa (mês, cenário, conta, filial, centro de custo).';
    }

    public function handle(Request $request): Stringable|string
    {
        $filters = array_filter([
            'month' => $request->has('month') ? (string) $request->string('month') : null,
            'scenario' => $request->has('scenario') ? (string) $request->string('scenario') : null,
            'financial_account_id' => $request->has('financial_account_id') ? (string) $request->string('financial_account_id') : null,
            'branch_id' => $request->has('branch_id') ? (string) $request->string('branch_id') : null,
            'cost_center_id' => $request->has('cost_center_id') ? (string) $request->string('cost_center_id') : null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($filters === []) {
            return json_encode(['error' => 'Informe ao menos um filtro.'], JSON_UNESCAPED_UNICODE);
        }

        return json_encode([
            'success' => true,
            'filters' => $filters,
            'ui_actions' => [
                ['type' => 'apply_dashboard_filters', 'filters' => $filters],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()->description('YYYY-MM'),
            'scenario' => $schema->string()->description('realizado|projetado'),
            'financial_account_id' => $schema->string(),
            'branch_id' => $schema->string(),
            'cost_center_id' => $schema->string(),
        ];
    }
}
