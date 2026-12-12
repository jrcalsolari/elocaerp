<?php

namespace App\Ai\Tools\FinancialCashFlow;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Financial\CashFlowDashboardService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCashFlowDashboardTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly CashFlowDashboardService $dashboardService,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna KPIs, projeção, movimentos e insights do fluxo de caixa do período (mesmos dados da tela).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.cash_flow.view')) {
            return $error;
        }

        $input = $this->resolveInput($request);

        return $this->json($this->dashboardService->present($input));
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

    /**
     * @return array<string, mixed>
     */
    private function resolveInput(Request $request): array
    {
        $ctx = $this->context->context;

        return array_filter([
            'month' => $request->has('month') ? (string) $request->string('month') : ($ctx['month'] ?? now()->format('Y-m')),
            'scenario' => $request->has('scenario') ? (string) $request->string('scenario') : ($ctx['scenario'] ?? 'realizado'),
            'financial_account_id' => $request->has('financial_account_id')
                ? (string) $request->string('financial_account_id')
                : ($ctx['financial_account_id'] ?? null),
            'branch_id' => $request->has('branch_id') ? (string) $request->string('branch_id') : ($ctx['branch_id'] ?? null),
            'cost_center_id' => $request->has('cost_center_id') ? (string) $request->string('cost_center_id') : ($ctx['cost_center_id'] ?? null),
        ], fn ($value) => $value !== null && $value !== '');
    }
}
