<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ChartOfAccountToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ChartOfAccountCopilotAgent implements Agent, Conversational, HasTools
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

        return <<<PROMPT
Você é o Assistente IA do plano de contas do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetChartOfAccountSchemaTool na 1ª mensagem.
2. QueryChartOfAccountsTool antes de criar — código deve ser único.
3. CreateChartOfAccountTool e UpdateChartOfAccountTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteChartOfAccountTool exige confirmação na UI.
5. Campos: code, name, type (asset|liability|equity|revenue|expense), dre_group, parent_code, active.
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
            app(ChartOfAccountToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
