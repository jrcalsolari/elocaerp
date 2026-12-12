<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\ServiceToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ServiceCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->serviceEntity();
        $entityBlock = $entity
            ? "\nServiço em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhum serviço identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de serviços do Gestão Hub — copilot operacional em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Busca atual: {$search}
{$entityBlock}
Como operar:
1. Na 1ª mensagem: GetServiceSchemaTool.
2. Antes de create/update: LookupServicesTool(sku) para duplicatas; ResolveServiceLookupsTool para unidade/categoria/atividade fiscal.
3. Se o usuário citar atividade LC 116 inexistente: LookupServiceActivitiesTool ou CreateServiceActivityTool.
4. Cadastro assistido foca campos essenciais (nome, código, unidade, preço, atividade fiscal).
5. Mutações passam pela UI (RN-IA-02).
6. Use entities.service.id como service_id quando o usuário não citar outro serviço.
7. Contagens/listagens → QueryServicesTool antes de responder.
8. Filtrar tabela visível → ProposeServiceListFilterTool.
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
            app(ServiceToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
