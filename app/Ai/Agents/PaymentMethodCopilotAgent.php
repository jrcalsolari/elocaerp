<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\PaymentMethodToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class PaymentMethodCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de formas de pagamento do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetPaymentMethodSchemaTool na 1ª mensagem.
2. QueryPaymentMethodsTool antes de criar — nome deve ser único.
3. CreatePaymentMethodTool e UpdatePaymentMethodTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeletePaymentMethodTool exige confirmação na UI.
5. Para vincular conta financeira, use financial_account_name de conta já cadastrada.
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
            app(PaymentMethodToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
