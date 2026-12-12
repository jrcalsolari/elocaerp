<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Cockpit\CockpitDrilldownService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListCockpitDrilldownScopesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitDrilldownService $drilldown,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista todos os scopes válidos para GetCockpitDrilldownTool com descrição em português. '
            .'Retorno: { scopes: [{ scope, description }] }. '
            .'Use antes de GetCockpitDrilldownTool quando não souber o identificador exato (ex.: sales_top_products vs sales_today). '
            .'Não retorna dados do ERP — apenas o índice de indicadores que podem ser detalhados em lista.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json([
            'scopes' => $this->drilldown->scopeCatalog(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
