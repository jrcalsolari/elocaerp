<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\PdvSettingsToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class PdvSettingsCopilotAgent implements Agent, Conversational, HasTools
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
        return <<<'PROMPT'
Você é o Assistente IA de configurações PDV do Gestão Hub.

Como operar:
1. GetPdvSettingsTool na 1ª mensagem — schema e valores atuais.
2. UpdatePdvSettingsTool salva alterações (confirmação na UI).
3. Resolva lookups por nome: partner_name, *_chart_of_account_name, cost_center_name, sales_channel_name, scale_name.
4. Após salvar, a página recarrega automaticamente.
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
            app(PdvSettingsToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
