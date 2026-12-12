<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\WarehouseToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class WarehouseCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->warehouseEntity();
        $entityBlock = $entity
            ? "\nDepósito em foco: {$entity['name']} ({$entity['code']}) (id: {$entity['id']})\n"
            : "\nNenhum depósito identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de depósitos do Gestão Hub — copilot operacional em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Busca atual: {$search}
{$entityBlock}
Como operar:
1. Na 1ª mensagem: GetWarehouseSchemaTool.
2. Antes de create/update: LookupWarehousesTool(code) para duplicatas; ResolveWarehouseLookupsTool para filial.
3. Se o tenant tem uma única filial ativa, branch_id é inferido automaticamente.
4. Cadastro assistido: filial + código + nome + ativo.
5. Mutações passam pela UI (RN-IA-02).
6. Use entities.warehouse.id como warehouse_id quando o usuário não citar outro depósito.
7. Contagens/listagens → QueryWarehousesTool antes de responder.
8. Filtrar tabela visível → ProposeWarehouseListFilterTool.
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
            app(WarehouseToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
