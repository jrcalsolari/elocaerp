<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFirstSaleTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna a primeira venda registrada no ERP: data, número, valor, cliente e status. '
            .'Use para "qual a data da primeira venda?", "quem comprou na primeira venda?", "primeira venda da empresa". '
            .'Retorno: { sale: { id, number, date, total, partner_name, status } } ou { sale: null } se não houver vendas. '
            .'Para total acumulado de todas as vendas use GetSalesSummaryTool com all_time=true. '
            .'Nunca invente a data — use apenas o campo date retornado por esta tool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json([
            'sale' => $this->indicators->salesFirstSaleDetail(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
