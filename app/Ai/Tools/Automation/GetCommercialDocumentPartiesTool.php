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

final class GetCommercialDocumentPartiesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CommercialDocumentPartyAutomationService $parties,
        private readonly ?CommercialDocument $triggerDocument,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lê parceiros vinculados ao documento comercial (papéis: customer, carrier, salesperson, etc.). '
            .'Omita commercial_document_id para usar o documento do gatilho atual.';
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
            return $this->json(['error' => 'Nenhum documento comercial informado ou no gatilho.']);
        }

        return $this->json($this->parties->partiesSnapshot($document->fresh()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'commercial_document_id' => $schema->string()->description('UUID do documento (opcional se houver gatilho).'),
        ];
    }
}
