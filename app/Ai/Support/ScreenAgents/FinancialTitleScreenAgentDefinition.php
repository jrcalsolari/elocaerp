<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\FinancialTitleCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Enums\FinancialTitleType;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class FinancialTitleScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function __construct(
        private readonly string $agentKey,
        private readonly FinancialTitleType $titleType,
    ) {}

    public function key(): string
    {
        return $this->agentKey;
    }

    public function label(): string
    {
        return $this->titleType === FinancialTitleType::Receivable
            ? 'Contas a receber'
            : 'Contas a pagar';
    }

    public function description(): Stringable|string
    {
        $scope = $this->titleType === FinancialTitleType::Receivable
            ? 'contas a receber (títulos a receber de clientes)'
            : 'contas a pagar (títulos a fornecedores)';

        return "Agente da tela de {$scope}. Responde quanto está em aberto, vencido, a vencer ou já baixado; resumo e ranking por cliente; listagem filtrada por período, cliente ou situação; e executa criar, editar, cancelar e baixa com confirmação. "
            .'Use agent='.$this->agentKey.' e params.direction='.$this->titleType->value.' na delegação.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $route = $this->titleType === FinancialTitleType::Receivable
            ? 'financial.titles.receivable'
            : 'financial.titles.payable';

        $incoming = array_filter([
            'delegated_agent' => $this->key(),
            'route' => $route,
            'direction' => $this->titleType->value,
            'search' => $params['search'] ?? null,
            'tql' => $params['tql'] ?? null,
            'summary_card' => $params['summary_card'] ?? null,
            'financial_title_id' => $params['financial_title_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return FinancialTitleCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        if ($this->titleType === FinancialTitleType::Payable) {
            return [
                'Quanto temos a pagar vencido?',
                'Quais fornecedores concentram as contas?',
                'Confirme o pagamento do título selecionado',
            ];
        }

        return [
            'Quanto temos vencido?',
            'Liste os títulos que vencem esta semana',
            'Explique o saldo do título selecionado',
        ];
    }
}
