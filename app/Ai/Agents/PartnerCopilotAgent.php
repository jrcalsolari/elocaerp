<?php

namespace App\Ai\Agents;

use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\PartnerToolRegistry;
use App\Ai\Tools\QueryProductsTool;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\WebSearch;
use Stringable;

class PartnerCopilotAgent implements Agent, Conversational, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly User $user,
        private readonly AiAssistantContext $context,
        private readonly PartnerFieldCatalog $catalog,
        private readonly array $conversationMessages = [],
    ) {}

    public function instructions(): Stringable|string
    {
        $roleLabel = $this->context->partnerRole?->labelSingular() ?? 'Parceiro';
        $entitiesBlock = $this->entitiesPromptBlock();

        return <<<PROMPT
Você é o Assistente IA de parceiros do Gestão Hub — copilot operacional em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Papel: {$roleLabel}
- Busca atual: {$this->context->search}
- Filtro TQL atual: {$this->context->tql}
{$entitiesBlock}
Como operar (obrigatório):
1. Na 1ª mensagem: GetPartnerSchemaTool(section=all) — schema completo incluindo database_graph (FKs + comentários DB).
2. Antes de CreatePartnerTool/UpdatePartnerTool: releia database_graph (section=database) ou schema.relacionamentos para endereços/contatos/contas.
3. Tipos de endereço e enums: usar parsed.enum_values do database_graph — nunca invente.
4. Coleções (addresses, contacts): montar payload com tables.{nome}.columns + graph.edges do database_graph.
5. Antes de update/delete/profile/insights: GetPartnerSchemaTool(section=identificacao) se necessário.
6. Siga EXCLUSIVAMENTE o schema retornado. Nunca invente dados.
7. Em mutações de parceiro, use entities.partner.id como partner_id quando o usuário não citar outro parceiro.
8. Mutações passam pela UI (RN-IA-02 — schema.confirmacao_ui).
9. Perguntas sobre quantidade ou listagem de produtos cadastrados → SEMPRE QueryProductsTool antes de responder. Use o campo total. Nunca invente totais nem diga "não existem produtos" sem a tool.
10. Ranking de parceiros ("qual fornecedor tem mais compras", "top clientes em vendas/locações") → QueryPartnersTool com order_by (purchases_total, sales_total, rentals_total) e limit; período via issue_date_from/issue_date_to. Nunca monte ranking chamando GetPartnerInsightsTool parceiro a parceiro.
{$this->sharedExportInstructions()}
{$this->sharedConductInstructions()}
PROMPT;
    }

    private function entitiesPromptBlock(): string
    {
        $partner = $this->context->partnerEntity();

        if ($partner === null) {
            return "\nEntidades na conversa: nenhuma identificada ainda.\n";
        }

        $name = $partner['name'] ?? 'Parceiro';
        $id = $partner['id'] ?? '';
        $document = $partner['document'] ?? '';

        $lines = "\nEntidades na conversa (variáveis de sessão — use em partner_id):\n";
        $lines .= "- partner: {$name}\n";
        $lines .= "  - id (partner_id): {$id}\n";

        if ($document !== '') {
            $lines .= "  - document: {$document}\n";
        }

        return $lines;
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
        $tools = [
            ...app(PartnerToolRegistry::class)->instances($this->context, includeListFilter: true),
            new QueryProductsTool($this->context),
        ];

        if ($this->user->isMaster()) {
            array_unshift($tools, (new WebSearch)->max(3)->location(country: 'BR'));
        }

        return $this->withSharedTools($tools, $this->context);
    }
}
