<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCommercialPipelineTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Pipeline comercial: orçamentos abertos, propostas, negociações pendentes. '
            .'Use para funil pré-venda / CRM comercial. Retorno: { tab_id: comercial, widgets[] }. '
            .'Para listar documentos use QueryCommercialDocumentsTool com type quotation/proposal/negotiation.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json($this->indicators->tabWidgetSummary('comercial'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
