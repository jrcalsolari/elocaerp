<?php

namespace App\Ai\Support;

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Ai\Tools\Automation\ListCustomerCommercialDocumentsTool;
use App\Ai\Tools\CommercialDocuments\GetCommercialDocumentSchemaTool;
use App\Ai\Tools\CommercialDocuments\GetCommercialDocumentTool;
use App\Ai\Tools\CommercialDocuments\QueryCommercialDocumentsTool;
use App\Models\CommercialDocument;
use App\Services\Automation\CommercialDocumentPartyAutomationService;
use Laravel\Ai\Contracts\Tool;

class CommercialDocumentToolRegistry
{
    /**
     * Tools somente leitura do copiloto comercial (mutações comerciais ficam para uma entrega futura, com confirmação).
     *
     * @return list<Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        $record = $context->currentRecord();
        $anchor = $record !== null && $record['entity_type'] === 'commercial_document'
            ? CommercialDocument::query()->find($record['id'])
            : null;

        return [
            new GetCommercialDocumentSchemaTool($context, app(DatabaseSchemaCatalog::class)),
            new QueryCommercialDocumentsTool($context),
            new GetCommercialDocumentTool($context),
            new ListCustomerCommercialDocumentsTool(app(CommercialDocumentPartyAutomationService::class), $anchor),
        ];
    }
}
