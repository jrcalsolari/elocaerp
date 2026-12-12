<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetBillingSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Resumo de ciclos de faturamento de locação (BillingCycle): a gerar, a vencer, faturados, bloqueados. '
            .'Requer permissão fiscal.documents.view. '
            .'Use para perguntas sobre faturamento de locação/contratos — NÃO é o mesmo que vendas (GetSalesSummaryTool). '
            .'Com from/to (via ResolveRelativeDateTool): filtra por due_date ou período do ciclo. '
            .'Sem parâmetros: totais gerais. Retorno inclui invoiced, total, period quando filtrado.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->billingSummary(
            $request->has('from') ? (string) $request->string('from') : null,
            $request->has('to') ? (string) $request->string('to') : null,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description(CockpitToolDocs::DATE_FROM.' Opcional.'),
            'to' => $schema->string()->description(CockpitToolDocs::DATE_TO.' Opcional.'),
        ];
    }
}
