<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\ProductUnitToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ProductUnitCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de unidades de produto do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetProductUnitSchemaTool na 1ª mensagem.
2. QueryProductUnitsTool antes de criar — código deve ser único.
3. CreateProductUnitTool e UpdateProductUnitTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteProductUnitTool exige confirmação na UI.
5. Campos: code (max 10), name, active.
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
            app(ProductUnitToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
