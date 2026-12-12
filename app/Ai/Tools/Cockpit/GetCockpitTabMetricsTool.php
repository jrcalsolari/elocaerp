<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use App\Services\Cockpit\CockpitTabRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCockpitTabMetricsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
        private readonly CockpitTabRegistry $registry,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna indicadores e gráficos completos de uma área do ERP (vendas, financeiro, locações, estoque, etc.). '
            .'Use para visão ampla de um módulo quando o usuário perguntar de forma genérica ("como estão as vendas?", "situação financeira"). '
            .'Retorno: { tabId, widgets[], charts[], loadedAt }. Cada widget tem key, label, value, count, format, drilldownScope. '
            .'Para detalhar linhas de um indicador use GetCockpitDrilldownTool com o drilldownScope. '
            .'Para totais em período customizado prefira tools específicas (GetSalesSummaryTool, GetBillingSummaryTool).';
    }

    public function handle(Request $request): Stringable|string
    {
        $tabId = (string) $request->string('tab_id', 'geral');

        if ($error = $this->checkPermission($this->permissionForCockpitTab($tabId))) {
            return $error;
        }

        if (! $this->registry->isTabAccessible($tabId)) {
            return $this->json([
                'error' => "Área desconhecida ou não contratada pela empresa: {$tabId}",
                'available_areas' => array_column($this->registry->definitions(), 'id'),
            ]);
        }

        return $this->json($this->indicators->tabMetrics($tabId));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tab_id' => $schema->string()->description(CockpitToolDocs::TAB_IDS)->required(),
        ];
    }
}
