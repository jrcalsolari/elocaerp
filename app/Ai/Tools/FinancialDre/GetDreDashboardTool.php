<?php

namespace App\Ai\Tools\FinancialDre;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Financial\DreService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetDreDashboardTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly DreService $dreService,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna DRE do mês, KPIs, demonstrativo, waterfall e insights (mesmos dados da tela).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.reports.view')) {
            return $error;
        }

        $ctx = $this->context->context;
        $month = $request->has('month')
            ? (string) $request->string('month')
            : (is_string($ctx['month'] ?? null) ? $ctx['month'] : now()->format('Y-m'));
        $compare = $request->has('compare')
            ? (string) $request->string('compare')
            : (is_string($ctx['compare'] ?? null) ? $ctx['compare'] : 'previous_month');

        return $this->json($this->dreService->dashboard($month, $compare));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()->description('YYYY-MM'),
            'compare' => $schema->string()->description('previous_month|previous_year'),
        ];
    }
}
