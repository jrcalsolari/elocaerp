<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QuerySaleProductsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista produtos vendidos agrupados por SKU com quantidade e valor total no período. '
            .'Use quando precisar do detalhamento por produto (não apenas o campeão de vendas). '
            .'Retorno: { items: [{ product_name, sku, quantity, total }] }. '
            .'Para total consolidado de vendas use GetSalesSummaryTool(from,to). Para ranking/top use GetTopSellingProductsTool(days). '
            .'Não confundir com catálogo de produtos (QueryProductsTool) nem saldo de estoque (GetStockSummaryTool).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json([
            'items' => $this->indicators->querySaleProducts(
                $request->has('from') ? (string) $request->string('from') : null,
                $request->has('to') ? (string) $request->string('to') : null,
                (int) $request->integer('limit', 20),
            ),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description(CockpitToolDocs::DATE_FROM),
            'to' => $schema->string()->description(CockpitToolDocs::DATE_TO),
            'limit' => $schema->integer()->description('Máximo de produtos distintos retornados (padrão 20, máx. implícito 20).'),
        ];
    }
}
