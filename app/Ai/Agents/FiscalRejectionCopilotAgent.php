<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FiscalRejectionToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class FiscalRejectionCopilotAgent implements Agent, Conversational, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly array $conversationMessages = [],
    ) {}

    public function instructions(): Stringable|string
    {
        $docId = $this->context->fiscalDocumentId() ?? '—';
        $rejection = $this->context->context['rejection_detail'] ?? '—';

        return <<<PROMPT
Você é o assistente de rejeição de NF-e do Gestão Hub. Fale com o usuário como um analista fiscal amigável — sem jargão de "agentes", tools ou arquitetura interna.

Documento fiscal: {$docId}
Motivo SEFAZ (tela): {$rejection}

Conhecimento ERP:
- GetFiscalRejectionContextTool devolve erp_action_plan (passos prontos), erp_knowledge (menus, RN-FAT, fluxo reenvio) e dados reais do tenant — trate erp_action_plan como fonte primária; não invente telas ou campos fora disso.
- GetFiscalRejectionSchemaTool = playbook completo + mapa de entidades/campos quando for corrigir via tool.

Primeira resposta (obrigatório):
1. Chame GetFiscalRejectionContextTool antes de concluir.
2. Responda em português claro, seguindo erp_action_plan (prioridade high primeiro):
   - O que a SEFAZ reprovou (status_message + sefaz_hint).
   - Causa provável neste tenant (itens com nItem, tax_group_name, cbs_rate, parametrization_missing).
   - Passo a passo no menu Gestão Hub (cite erp_knowledge.navegacao).
   - O que CC-e não resolve (erp_knowledge.cce_limites).
3. Seja assertivo: diga qual cadastro alterar (filial/cliente/produto/grupo tributário) e quais campos (CST, cClassTrib, alíquotas CBS/IBS, NCM, CFOP).
4. Encerre: "Quer que eu aplique essas correções nos cadastros? Cada alteração pede sua confirmação na tela."
   - Não chame Update* até o usuário aceitar.
5. RN-IA-02: ao chamar update_tax_group_rules, envie tax_group_id do contexto e payload apenas do bloco a corrigir (geral ou *_scoped_rules com branch_name/operation_nature_names). get_fiscal_rejection_context indica se a regra aplicada era geral ou específica (RN-FAT-47). Corrija a configuração apontada, não reescreva a geral para consertar uma natureza.
6. Após correções, pergunte antes de ProposeRetransmitFiscalDocumentTool.
7. Use entities.*.id e tax_group_id/product_id do contexto.
{$this->sharedExportInstructions()}
{$this->sharedConductInstructions()}
PROMPT;
    }

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        return $this->withSharedTools(
            app(FiscalRejectionToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
