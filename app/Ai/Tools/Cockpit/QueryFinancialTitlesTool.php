<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryFinancialTitlesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista títulos financeiros individuais (contas a receber ou a pagar) com filtro opcional de período por due_date. '
            .'Use quando precisar de detalhes linha a linha: descrição, valor, vencimento, status. '
            .'Retorno: { items: [{ id, description, amount, due_date, status, type }] }. Máximo configurável via limit. '
            .'Para totais agregados use GetFinancialSummaryTool. Obtenha from/to com ResolveRelativeDateTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.view')) {
            return $error;
        }

        return $this->json([
            'items' => $this->indicators->queryFinancialTitles(
                (string) $request->string('type', 'receivable'),
                $request->has('from') ? (string) $request->string('from') : null,
                $request->has('to') ? (string) $request->string('to') : null,
                (int) $request->integer('limit', 20),
                (string) $request->string('order', 'asc'),
            ),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description(CockpitToolDocs::FINANCIAL_TYPE)->required(),
            'from' => $schema->string()->description(CockpitToolDocs::DATE_FROM.' Filtra due_date >= from.'),
            'to' => $schema->string()->description(CockpitToolDocs::DATE_TO.' Filtra due_date <= to.'),
            'order' => $schema->string()->description('Ordem por vencimento: asc (mais antigo primeiro, padrão) ou desc (mais recente primeiro).'),
            'limit' => $schema->integer()->description('Máximo de títulos retornados (padrão 20). '.CockpitToolDocs::LIMIT_ROWS),
        ];
    }
}
