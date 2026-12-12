<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSalesSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta vendas (documentos comerciais type=sale, excluindo cancelados). '
            .'Modo A — sem parâmetros: indicadores resumidos do mês (hoje, mês, pendentes, devoluções). NÃO use para total histórico. '
            .'Modo B — all_time=true: total de TODAS as vendas { sales_count, sales_total, first_sale }. Use para "total geral", "independente do período", "todas as vendas". '
            .'Modo C — com from e/ou to: agregado do período. Obtenha from/to via ResolveRelativeDateTool. '
            .'Para data/cliente da primeira venda use GetFirstSaleTool. '
            .'Para ranking de produtos use GetTopSellingProductsTool. '
            .'Não confundir com faturamento de locação (GetBillingSummaryTool).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        if ($request->boolean('all_time')) {
            $from = $this->indicators->salesFirstSaleDate();
            $to = now()->toDateString();
            $payload = $this->indicators->salesSummaryForPeriod($from, $to);
            $payload['all_time'] = true;
            $payload['first_sale'] = $this->indicators->salesFirstSaleDetail();

            return $this->json($payload);
        }

        if ($request->has('from') || $request->has('to')) {
            $from = $request->has('from') ? (string) $request->string('from') : null;
            $to = $request->has('to') ? (string) $request->string('to') : null;

            if ($from === '') {
                $from = null;
            }

            if ($to === '') {
                $to = null;
            }

            return $this->json($this->indicators->salesSummaryForPeriod($from, $to));
        }

        return $this->json($this->indicators->tabWidgetSummary('vendas'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'all_time' => $schema->boolean()->description('true = total histórico de todas as vendas (desde a primeira até hoje). Use quando o usuário pedir total geral, todo o histórico ou independente do período.'),
            'from' => $schema->string()->description(CockpitToolDocs::DATE_FROM.' Somente no modo C (período customizado).'),
            'to' => $schema->string()->description(CockpitToolDocs::DATE_TO.' Somente no modo C (período customizado).'),
        ];
    }
}
