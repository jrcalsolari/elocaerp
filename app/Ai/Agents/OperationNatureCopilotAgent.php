<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\OperationNatureToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class OperationNatureCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->operationNatureEntity();
        $entityBlock = $entity
            ? "\nNatureza em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhuma natureza de operação identificada na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de naturezas de operação fiscal do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetOperationNatureSchemaTool na 1ª mensagem.
2. LookupOperationNaturesTool antes de update/delete.
3. tax_group_name no payload resolve automaticamente para tax_group_id.
4. CFOPs devem existir no catálogo fiscal ativo.
5. Mutações passam pela UI (RN-IA-02).
6. Use entities.operation_nature.id como operation_nature_id quando o usuário não citar outra.
7. Contagens/listagens → QueryOperationNaturesTool antes de responder.
8. Filtrar tabela visível → ProposeOperationNatureListFilterTool.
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
            app(OperationNatureToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
