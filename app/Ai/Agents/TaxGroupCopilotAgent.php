<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\TaxGroupToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class TaxGroupCopilotAgent implements Agent, Conversational, HasTools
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
        $search = $this->context->search ?: '—';
        $entity = $this->context->taxGroupEntity();
        $entityBlock = $entity
            ? "\nGrupo em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhum grupo tributário identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de grupos tributários do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetTaxGroupSchemaTool na 1ª mensagem.
2. GetTaxGroupTool para ver regras completas (gerais + *_scoped_rules + UF).
3. UpdateTaxGroupRulesTool quando o usuário alterar só regras tributárias. Use ipi_scoped_rules (etc.) para filial/natureza; bloco ipi sem escopo altera só a regra geral e não apaga as demais. Omitir *_scoped_rules não remove configurações já salvas; array vazio substitui o conjunto daquele imposto.
4. Mutações passam pela UI (RN-IA-02).
5. is_default=true desmarca outros grupos padrão automaticamente.
6. Use entities.tax_group.id como tax_group_id quando o usuário não citar outro.
7. Contagens/listagens → QueryTaxGroupsTool antes de responder.
8. Filtrar tabela visível → ProposeTaxGroupListFilterTool.
9. "Quanto de imposto", comparar grupos, naturezas ou UF → SimulateFiscalTaxesTool (motor fiscal real). Nunca calcule impostos você mesmo; mostre os valores devolvidos e explique o que muda entre cenários.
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
            app(TaxGroupToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
