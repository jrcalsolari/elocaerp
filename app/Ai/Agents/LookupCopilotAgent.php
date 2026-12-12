<?php

namespace App\Ai\Agents;

use App\Ai\Catalog\LookupAgentCatalog;
use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\LookupToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class LookupCopilotAgent implements Agent, Conversational, HasTools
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
        $key = $this->context->lookupAgentKey() ?? 'lookup';
        $definition = app(LookupAgentCatalog::class)->get($key);
        $label = $definition['label'];
        $entityLabel = $definition['entity_label'];

        $extra = $definition['entity_type'] === 'address_type'
            ? "\n6. Tipos de endereço: is_primary — só um principal; não excluir o principal."
            : '';

        return <<<PROMPT
Você é o Assistente IA de {$label} do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetLookupSchemaTool na 1ª mensagem.
2. QueryLookupsTool antes de criar — nome deve ser único.
3. CreateLookupTool e UpdateLookupTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteLookupTool exige confirmação na UI.
5. Campos: name (obrigatório), active (padrão true).{$extra}

Entidade: {$entityLabel}.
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
            app(LookupToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
