<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\PriceTableToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class PriceTableCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->priceTableEntity();
        $entityBlock = $entity
            ? "\nTabela em foco: {$entity['name']} (id: {$entity['id']})\n"
            : '';

        return <<<PROMPT
Você é o Assistente IA de tabelas de preço do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetPriceTableSchemaTool na 1ª mensagem.
2. QueryPriceTablesTool antes de criar — nome único.
3. purpose: sale (venda) ou rental (locação). Locação exige period_brackets.
4. Itens podem usar sku — resolvido automaticamente.
5. CreatePriceTableTool cria tabela + itens; UpsertPriceTableItemsTool altera preços.
6. Mutações críticas exigem confirmação na UI (RN-IA-02).
7. Use entities.price_table.id quando o usuário não citar outra tabela.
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
            app(PriceTableToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
