<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FinancialTitleAgentQuery;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Financial\FinancialTitleSummaryService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFinancialTitleSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FinancialTitleAgentQuery $agentQuery,
        private readonly FinancialTitleSummaryService $summaryService,
    ) {}

    public function description(): Stringable|string
    {
        return 'Números oficiais da tela. Use para qualquer "quanto", "total", "saldo", "resumo" ou ranking — nunca estime nem some a listagem. '
            .'Buckets: overdue=vencidos em aberto, due_today=vence hoje, upcoming=vence depois de hoje, open=todo o em aberto (vencido+hoje+a vencer), received=já baixados, total=exceto cancelados. '
            .'Cada bucket tem count (quantidade) e total (valor). Para "em aberto" leia open.total. '
            .'by_partner=true (include_aging é o mesmo) devolve summary.by_partner: uma linha por cliente, com partner_name, open_count, open_total, overdue_total e aging (1_30, 31_60, 61_90, 90_plus). '
            .'card, period, due_from, due_to e partner recortam o cálculo antes dos totais.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.view')) {
            return $error;
        }

        $query = $this->agentQuery->baseForContext($this->context);
        $this->agentQuery->applyFilters($query, $this->agentQuery->filtersFromToolRequest($request));

        $summary = $this->summaryService->summarize(clone $query);
        $summary['trends'] = $this->summaryService->trends(clone $query);

        $upcomingDays = (int) $request->integer('upcoming_days', 0);

        if ($upcomingDays > 0) {
            $summary['upcoming_within_days'] = $this->summaryService->upcomingWithinDays(clone $query, min(365, $upcomingDays));
            $summary['upcoming_within_days']['days'] = min(365, $upcomingDays);
        }

        if ($request->boolean('by_partner') || $request->boolean('include_aging')) {
            $summary['by_partner'] = $this->summaryService->openByPartner(clone $query);
        }

        return $this->json(['summary' => $summary]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'by_partner' => $schema->boolean()->description('true para resumo, ranking ou aging por cliente. Cada linha traz partner_name e open_total'),
            'include_aging' => $schema->boolean()->description('Sinônimo de by_partner. Use um dos dois quando a pergunta for por cliente'),
            'partner' => $schema->string()->description('Restringe ao nome, nome fantasia ou razão social do cliente/fornecedor'),
            'search' => $schema->string()->description('Texto na descrição do título ou no nome do cliente/fornecedor'),
            'card' => $schema->string()->enum(['overdue', 'due_today', 'upcoming', 'open', 'received', 'total'])->description('Recorta todos os buckets: overdue, due_today, upcoming, open, received ou total'),
            'period' => $schema->string()->enum(['today', 'this_week', 'this_month', 'last_month', 'next_month', 'custom', 'all'])->description('Recorte pelo vencimento. custom exige period_start e period_end'),
            'period_start' => $schema->string()->description('Início YYYY-MM-DD quando period=custom'),
            'period_end' => $schema->string()->description('Fim YYYY-MM-DD quando period=custom'),
            'due_from' => $schema->string()->description('Vencimento a partir de YYYY-MM-DD'),
            'due_to' => $schema->string()->description('Vencimento até YYYY-MM-DD'),
            'upcoming_days' => $schema->integer()->description('Se > 0, inclui upcoming_within_days: em aberto que vence entre amanhã e daqui a N dias'),
        ];
    }
}
