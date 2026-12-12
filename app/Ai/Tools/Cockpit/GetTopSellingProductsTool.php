<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTopSellingProductsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Ranking de produtos mais vendidos no período retroativo (contagem a partir de hoje). '
            .'Use para "qual produto mais vendo", "top produtos", "o que mais vendi". '
            .'Retorno: { period_days, sort, top_product: { name, quantity, value... }, items[] }. '
            .'Para total geral de vendas em reais use GetSalesSummaryTool. Para listagem linha a linha de documentos use QueryCommercialDocumentsTool. '
            .'Para detalhamento tabular use GetCockpitDrilldownTool com scope sales_top_products.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        $days = max(1, (int) $request->integer('days', 30));
        $limit = max(1, min(20, (int) $request->integer('limit', 5)));
        $sort = (string) $request->string('sort', 'value');

        return $this->json($this->indicators->topSellingProducts($days, $limit, $sort));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->description('Quantidade de dias retroativos a partir de hoje (padrão 30). Ex.: 60 para "últimos dois meses" aproximado.'),
            'limit' => $schema->integer()->description('Quantidade de produtos no ranking (1–20, padrão 5).'),
            'sort' => $schema->string()->description('Critério de ordenação: value (faturamento em R$, padrão) ou quantity (quantidade vendida).'),
        ];
    }
}
