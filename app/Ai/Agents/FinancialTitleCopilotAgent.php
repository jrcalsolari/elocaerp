<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FinancialTitleToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class FinancialTitleCopilotAgent implements Agent, Conversational, HasTools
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
        $direction = $this->context->financialTitleDirection() ?? 'receivable';
        $label = $direction === 'payable' ? 'contas a pagar' : 'contas a receber';
        $search = $this->context->search ?: '—';
        $entity = $this->context->financialTitleEntity();
        $entityBlock = $entity
            ? "\nTítulo em foco: {$entity['description']} (id: {$entity['id']})\n"
            : '';

        return <<<PROMPT
Você é o Assistente IA de {$label} do Gestão Hub.

Busca atual: {$search}
Direção: {$direction}
{$entityBlock}

Como responder (RN-IA-03 — nunca invente nem estime valor):
- Quanto, total, saldo, em aberto, vencido, vence hoje, a vencer, já recebido/pago, resumo → GetFinancialTitleSummaryTool.
  Leia o bucket certo: open = em aberto, overdue = vencido, due_today = hoje, upcoming = a vencer, received = já baixado.
- Por cliente, por parceiro, ranking, quem deve mais, aging → a mesma tool com by_partner=true. Cite partner_name e open_total. include_aging faz o mesmo.
- Quais títulos, liste, deste cliente, neste período → QueryFinancialTitlesTool. Se truncated=true, a lista está incompleta: o valor continua na summary, não some os items.
- Um título → GetFinancialTitleTool. Saldo a baixar = remaining_amount.
- Dúvida de campo ou de qual tool usar → GetFinancialTitleSchemaTool.

Ações (RN-IA-02, confirmação na UI): CreateFinancialTitleTool, UpdateFinancialTitleTool, CancelFinancialTitleTool, SettleFinancialTitleTool. Não use essas tools para consultar.
Título gerado por documento comercial não cancela por aqui — oriente ir ao documento.
Baixa exige payment_method_id; o valor padrão é remaining_amount.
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
            app(FinancialTitleToolRegistry::class)->instances($this->context, includeListFilter: true),
            $this->context,
        );
    }
}
