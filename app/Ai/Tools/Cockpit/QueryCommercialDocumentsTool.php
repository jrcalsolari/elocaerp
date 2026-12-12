<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryCommercialDocumentsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista documentos comerciais individuais filtrados por tipo e período (usa issue_date ou created_at). '
            .'Use para ver vendas, locações, orçamentos, O.S. ou chamados como registros (número, status, total, data). '
            .'Retorno: { items: [{ id, number, type, status, issue_date, total }] }. Limite implícito ~20. '
            .'Para totais de vendas use GetSalesSummaryTool. Para a primeira venda use GetFirstSaleTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json([
            'items' => $this->indicators->queryCommercialDocuments(
                (string) $request->string('type', 'all'),
                $request->has('from') ? (string) $request->string('from') : null,
                $request->has('to') ? (string) $request->string('to') : null,
            ),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description(CockpitToolDocs::COMMERCIAL_DOC_TYPE)->required(),
            'from' => $schema->string()->description(CockpitToolDocs::DATE_FROM),
            'to' => $schema->string()->description(CockpitToolDocs::DATE_TO),
        ];
    }
}
