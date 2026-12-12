<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FinancialTitleAgentQuery;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryFinancialTitlesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FinancialTitleAgentQuery $agentQuery,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista títulos da direção da tela (receber ou pagar) para perguntas de "quais", "liste" e "deste cliente". '
            .'Não use para "quanto" ou "total": a lista vai até 50 linhas e somar amount/remaining_amount erra o saldo. '
            .'Totais, saldo em aberto e resumo por cliente ficam em GetFinancialTitleSummaryTool. '
            .'remaining_amount de cada item é o saldo (amount - paid_amount). '
            .'Se truncated=true, total é a contagem do filtro e items é só uma página.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.view')) {
            return $error;
        }

        $query = $this->agentQuery->baseForContext($this->context);
        $this->agentQuery->applyFilters($query, $this->agentQuery->filtersFromToolRequest($request));

        $limit = min(50, max(1, (int) $request->integer('limit', 20)));
        $total = (clone $query)->count();

        StatusDefinitionJoin::addLabelSelect($query, EntityType::FinancialTitle);

        $items = $query
            ->orderBy('due_date')
            ->limit($limit)
            ->get()
            ->map(function ($title) {
                $remaining = max(0, (float) $title->amount - (float) $title->paid_amount);

                return [
                    'id' => $title->id,
                    'description' => $title->description,
                    'partner_id' => $title->partner_id,
                    'partner_name' => $title->partner?->name,
                    'amount' => (float) $title->amount,
                    'paid_amount' => (float) $title->paid_amount,
                    'remaining_amount' => $remaining,
                    'due_date' => $title->due_date?->format('Y-m-d'),
                    'status' => $title->status,
                    'status_label' => $title->displayStatus() === 'overdue' ? 'Atrasado' : ($title->getAttribute('status_label') ?? $title->status),
                    'display_status' => $title->displayStatus(),
                ];
            })
            ->values()
            ->all();

        $payload = [
            'total' => $total,
            'returned' => count($items),
            'truncated' => $total > count($items),
            'items' => $items,
        ];

        if ($payload['truncated']) {
            $payload['note'] = 'Lista parcial. Para valores e resumo por cliente use GetFinancialTitleSummaryTool; não some estes items.';
        }

        return $this->json($payload);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Texto na descrição do título ou no nome do cliente/fornecedor'),
            'partner' => $schema->string()->description('Nome, nome fantasia ou razão social do cliente (receber) ou fornecedor (pagar)'),
            'status' => $schema->string()->description('Situação exata: open, partial, paid, cancelled ou outra chave do catálogo de status'),
            'card' => $schema->string()->enum(['overdue', 'due_today', 'upcoming', 'open', 'received', 'total'])->description('overdue=vencidos em aberto, due_today=vence hoje, upcoming=vence depois de hoje, open=todo em aberto, received=já baixados, total=exceto cancelados'),
            'open_only' => $schema->boolean()->description('Só títulos em aberto. Ignorado se card vier preenchido'),
            'overdue_only' => $schema->boolean()->description('Só vencidos em aberto. Ignorado se card ou open_only vierem preenchidos'),
            'period' => $schema->string()->enum(['today', 'this_week', 'this_month', 'last_month', 'next_month', 'custom', 'all'])->description('Recorte pelo vencimento. custom exige period_start e period_end'),
            'period_start' => $schema->string()->description('Início YYYY-MM-DD quando period=custom'),
            'period_end' => $schema->string()->description('Fim YYYY-MM-DD quando period=custom'),
            'due_from' => $schema->string()->description('Vencimento a partir de YYYY-MM-DD'),
            'due_to' => $schema->string()->description('Vencimento até YYYY-MM-DD'),
            'limit' => $schema->integer()->description('Linhas devolvidas, de 1 a 50. Padrão 20. Não é o total do filtro'),
        ];
    }
}
