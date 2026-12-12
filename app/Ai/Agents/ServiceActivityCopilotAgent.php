<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\ServiceActivityToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ServiceActivityCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->serviceActivityEntity();
        $entityBlock = $entity
            ? "\nAtividade em foco: {$entity['description']} (id: {$entity['id']})\n"
            : "\nNenhuma atividade identificada na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de atividades de serviço fiscal do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetServiceActivitySchemaTool na 1ª mensagem.
2. LookupServiceActivitiesTool antes de criar — service_code deve ser único.
3. LookupLc116Tool para preencher código/descrição a partir do catálogo LC 116.
4. Mutações passam pela UI (RN-IA-02).
5. Campos essenciais: description, service_code, iss_rate, iss_exigibility, nbs_code, active.
6. Use entities.service_activity.id como service_activity_id quando o usuário não citar outra.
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
            app(ServiceActivityToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
