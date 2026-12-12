<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Services\Partner\PartnerInsightService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPartnerInsightsTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PartnerInsightService $insights,
    ) {
        $this->withoutApproval();
    }

    public function description(): Stringable|string
    {
        return 'Métricas consolidadas de um parceiro específico: documentos comerciais por tipo (vendas, locações, orçamentos…), títulos financeiros (a receber/pagar) e documentos fiscais. '
            .'Use após LookupPartnersTool quando o usuário perguntar "quanto o cliente X comprou?", "locações do fornecedor Y", "contas em aberto do parceiro Z". '
            .'Requer permissão partners.view. '
            .'Retorno: { partner_id, partner_name, commercial_documents, financial_titles, fiscal_documents }. '
            .'Nunca invente números — sempre passe partner_id UUID válido.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.view')) {
            return $error;
        }

        $partnerId = (string) $request->string('partner_id');

        try {
            $data = $this->insights->forPartner($partnerId);
        } catch (\Throwable) {
            return $this->json(['error' => 'Parceiro não encontrado.']);
        }

        return $this->json($data);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_id' => $schema->string()->description(CockpitToolDocs::PARTNER_ID)->required(),
        ];
    }
}
