<?php

namespace App\Ai\Tools\FiscalRejection;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FiscalDocument;
use App\Services\Fiscal\FiscalRejectionContextBuilder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFiscalRejectionContextTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FiscalRejectionContextBuilder $builder,
    ) {}

    public function description(): Stringable|string
    {
        return 'Snapshot da NF-e rejeitada: SEFAZ (cStat/xMotivo), filial, destinatário, itens, RN-FAT-04 e agentes sugeridos. '
            .'Obrigatório na primeira resposta do analista de rejeição.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.documents.view')) {
            return $error;
        }

        $documentId = (string) $request->string('fiscal_document_id');

        if ($documentId === '' || ! Str::isUuid($documentId)) {
            $documentId = (string) ($this->context->fiscalDocumentId() ?? '');
        }

        if ($documentId === '' || ! Str::isUuid($documentId)) {
            return $this->json(['error' => 'Informe fiscal_document_id ou abra o assistente a partir de uma NF-e rejeitada.']);
        }

        $document = FiscalDocument::query()->find($documentId);

        if (! $document) {
            return $this->json(['error' => 'Documento fiscal não encontrado.']);
        }

        $status = $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status;

        if ($status !== 'rejected') {
            return $this->json([
                'error' => 'O documento não está rejeitado; contexto disponível apenas para NF-e rejeitada.',
                'status' => $status,
            ]);
        }

        return $this->json($this->builder->build($document));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fiscal_document_id' => $schema->string()->description('UUID do documento fiscal rejeitado'),
        ];
    }
}
