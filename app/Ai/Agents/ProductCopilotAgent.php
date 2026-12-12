<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\ProductToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ProductCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->productEntity();
        $entityBlock = $entity
            ? "\nProduto em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhum produto identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de produtos do Gestão Hub — copilot operacional em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Busca atual: {$search}
{$entityBlock}
Como operar:
1. Na 1ª mensagem: GetProductSchemaTool.
2. Antes de create/update: LookupProductsTool(sku) para duplicatas; ResolveProductLookupsTool para unidade/categoria/NCM.
3. Cadastro assistido foca campos essenciais (nome, SKU, control_mode, unidade, preços, flags venda/locação).
4. Mutações passam pela UI (RN-IA-02).
5. Use entities.product.id como product_id quando o usuário não citar outro produto.
6. Contagens/listagens → QueryProductsTool antes de responder.
7. Filtrar tabela visível → ProposeProductListFilterTool.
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
            app(ProductToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
