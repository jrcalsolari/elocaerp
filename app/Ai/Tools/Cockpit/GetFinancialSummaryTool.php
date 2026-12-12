<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFinancialSummaryTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Resumo agregado de títulos financeiros por situação: vencidos, vencendo hoje, a vencer, em aberto, recebidos/pagos e total geral. '
            .'Para "em aberto" / "a pagar" / "a receber" use o bucket open (vencidos + hoje + a vencer). '
            .'Nunca use total para "em aberto" — total inclui títulos já pagos/recebidos. '
            .'Use para perguntas de totais (não lista linha a linha). '
            .'Retorno: buckets com count e total por categoria. '
            .'Para listar títulos individuais use QueryFinancialTitlesTool. Para detalhar em lista use scopes receivable_* ou payable_* no GetCockpitDrilldownTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.view')) {
            return $error;
        }

        $type = $request->has('type') ? (string) $request->string('type') : null;

        return $this->json($this->indicators->financialSummary($type));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description(CockpitToolDocs::FINANCIAL_TYPE.' Omita para retornar receivable e payable juntos.'),
        ];
    }
}
