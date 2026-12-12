<?php

declare(strict_types=1);

namespace App\Ai\Tools\Automation;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\CommercialDocument;
use App\Services\Automation\CommercialDocumentPartyAutomationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

final class ListCustomerCommercialDocumentsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CommercialDocumentPartyAutomationService $parties,
        private readonly ?CommercialDocument $triggerDocument,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista documentos comerciais anteriores do **mesmo cliente** do documento em contexto, com papéis vinculados (inclui transportadora). '
            .'Use para copiar dados do histórico (ex.: última venda com carrier).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        $document = $this->parties->resolveDocument(
            $request->has('commercial_document_id') ? (string) $request->string('commercial_document_id') : null,
            $this->triggerDocument,
        );

        if ($document === null) {
            return $this->json(['error' => 'Nenhum documento comercial no gatilho.']);
        }

        $types = $request->array('types');
        $types = is_array($types) && $types !== [] ? array_map('strval', $types) : ['sale', 'rental'];
        $limit = min(20, max(1, (int) $request->integer('limit', 10)));

        $items = $this->parties->customerDocumentHistory($document, $types, $limit);

        return $this->json([
            'customer_from_document' => $document->fresh()->customer?->partner_id,
            'items' => $items,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'commercial_document_id' => $schema->string()->description('UUID do documento âncora (opcional).'),
            'types' => $schema->array()->description('Tipos: sale, rental, quotation, etc.'),
            'limit' => $schema->integer()->description('Máximo de linhas (1-20).'),
        ];
    }
}
