<?php

declare(strict_types=1);

namespace App\Ai\Tools\Automation;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Services\Automation\CommercialDocumentPartyAutomationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

final class SetCommercialDocumentPartyTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CommercialDocumentPartyAutomationService $parties,
        private readonly ?CommercialDocument $triggerDocument,
        private readonly ?Agent $workflowAgent,
    ) {}

    public function description(): Stringable|string
    {
        return 'Define ou substitui um parceiro em um papel do documento comercial (ex.: role=carrier). '
            .'Somente quando a autonomia do cargo permitir alteração e houver fonte confiável no histórico ou cadastro.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.update')) {
            return $error;
        }

        $document = $this->parties->resolveDocument(
            $request->has('commercial_document_id') ? (string) $request->string('commercial_document_id') : null,
            $this->triggerDocument,
        );

        if ($document === null) {
            return $this->json(['error' => 'Documento não encontrado.']);
        }

        $partnerId = trim((string) $request->string('partner_id'));
        $role = trim((string) $request->string('role'));

        if ($partnerId === '' || $role === '') {
            return $this->json(['error' => 'Informe partner_id e role.']);
        }

        $causer = $this->workflowAgent !== null ? 'Feito pelo '.$this->workflowAgent->name : 'Automação';

        $result = $this->parties->setParty($document->fresh(), $partnerId, $role, $causer);

        return $this->json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'commercial_document_id' => $schema->string()->description('UUID do documento (opcional se houver gatilho).'),
            'partner_id' => $schema->string()->description('UUID do parceiro.')->required(),
            'role' => $schema->string()->description('Papel: carrier, customer, salesperson, supplier, technician.')->required(),
        ];
    }
}
