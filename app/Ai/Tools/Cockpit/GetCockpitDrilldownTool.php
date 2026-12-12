<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCockpitDrilldownTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Expande um indicador do ERP em tabela detalhada (até ~20 linhas) com colunas, valores e rota de listagem no sistema. '
            .'Use quando o usuário pedir "detalhes", "lista", "quais são" ou quiser ver os registros por trás de um número/resumo. '
            .'Retorno: { scope, title, columns[], rows[], listRoute, summary? }. '
            .'Consulte ListCockpitDrilldownScopesTool para scopes válidos antes de chamar. '
            .'Para totais agregados prefira GetCockpitTabMetricsTool ou tools de resumo (GetSalesSummaryTool, etc.).';
    }

    public function handle(Request $request): Stringable|string
    {
        $scope = (string) $request->string('scope');

        if ($error = $this->checkPermission($this->permissionForDrilldownScope($scope))) {
            return $error;
        }

        try {
            return $this->json($this->indicators->drilldown($scope));
        } catch (\Throwable $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->description(CockpitToolDocs::DRILLDOWN_SCOPE)->required(),
        ];
    }
}
