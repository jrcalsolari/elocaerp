<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\NcmToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class NcmCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->ncmEntity();
        $entityBlock = $entity
            ? "\nNCM em foco: {$entity['code']} — {$entity['description']} (id: {$entity['id']})\n"
            : "\nNenhum NCM identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de NCMs do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetNcmSchemaTool na 1ª mensagem.
2. LookupNcmsTool antes de criar — código deve ser único (8 dígitos).
3. CreateNcmTool preenche descrição via BrasilAPI se vazia; restaura soft-deleted.
4. SyncNcmsTool sincroniza catálogo completo com BrasilAPI.
5. Mutações passam pela UI (RN-IA-02).
6. Use entities.ncm.id como ncm_id quando o usuário não citar outro.
7. Contagens/listagens → QueryNcmsTool antes de responder.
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
            app(NcmToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
