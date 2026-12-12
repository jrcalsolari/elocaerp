<?php

namespace App\Ai\Tools\FiscalRejection;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Operation\SaleBillingService;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeRetransmitFiscalDocumentTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FiscalDocumentService $fiscalDocumentService,
    ) {
        $this->requireApproval('Aguardando confirmação para retransmitir a NF-e à SEFAZ.');
    }

    public function description(): Stringable|string
    {
        return 'Retransmite NF-e rejeitada ou em rascunho à SEFAZ. Use SOMENTE depois que o usuário pedir explicitamente para reenviar. Exige confirmação na UI (RN-IA-02).';
    }

    public function handle(Request $request): Stringable|string
    {
        if (! $this->user()->can('fiscal.documents.emit') && ! $this->user()->can('commercial.sales.invoice')) {
            return $this->json(['error' => 'Sem permissão para emitir/retransmitir NF-e (fiscal.documents.emit ou commercial.sales.invoice).']);
        }

        $documentId = (string) $request->string('fiscal_document_id');

        if ($documentId === '' || ! Str::isUuid($documentId)) {
            $documentId = (string) ($this->context->fiscalDocumentId() ?? '');
        }

        if ($documentId === '' || ! Str::isUuid($documentId)) {
            return $this->json(['error' => 'Informe fiscal_document_id.']);
        }

        $document = FiscalDocument::query()->find($documentId);

        if (! $document) {
            return $this->json(['error' => 'Documento fiscal não encontrado.']);
        }

        $status = $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status;

        if (in_array($status, ['cancelled', 'inutilized', 'denied', 'authorized'], true)) {
            return $this->json(['error' => 'Documento não pode ser retransmitido neste status.', 'status' => $status]);
        }

        if ($status === 'rejected' && (string) $document->status_code !== '656') {
            $document->update([
                'status' => 'draft',
                'status_code' => null,
                'status_message' => null,
                'number' => null,
                'access_key' => null,
                'protocol' => null,
                'receipt' => null,
                'authorized_at' => null,
            ]);
            $document = $document->fresh();
        }

        $document = $this->fiscalDocumentService->emit($document, async: false);

        $uiActions = [['type' => 'reload_workspace']];

        $commercial = $document->commercialDocument;
        $billFeedback = null;

        if ($commercial instanceof CommercialDocument
            && $commercial->type === CommercialDocumentType::Sale) {
            $billFeedback = app(SaleBillingService::class)->buildBillFeedback($commercial, $document);

            if ($billFeedback !== null) {
                $uiActions[] = [
                    'type' => 'sale_bill_result',
                    'payload' => $billFeedback,
                ];
            }
        }

        return $this->json([
            'success' => true,
            'fiscal_document_id' => $document->id,
            'status' => $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status,
            'status_label' => StatusDefinitionJoin::labelFor(EntityType::FiscalDocument, $document->status),
            'status_code' => $document->status_code,
            'status_message' => $document->status_message,
            'number' => $document->number,
            'bill_feedback' => $billFeedback,
            'ui_actions' => $uiActions,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fiscal_document_id' => $schema->string()->description('UUID do documento fiscal a retransmitir'),
        ];
    }
}
