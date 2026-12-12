<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\CommercialDocumentCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class CommercialDocumentScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'commercial-documents';
    }

    public function label(): string
    {
        return 'Documentos comerciais';
    }

    public function description(): Stringable|string
    {
        return 'Agente das telas de documentos (locação, orçamento, venda, OS, compras, chamados, envios, retornos, vistorias e reservas) — consulta e análise.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => is_string($params['route'] ?? null) ? $params['route'] : 'commercial.rentals.index',
        ];

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return CommercialDocumentCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        return match ($context->commercialDocumentType()?->value) {
            'quotation' => [
                'Quantos orçamentos estão em aberto e quanto somam?',
                'Quais orçamentos estão com a validade vencida?',
                'Qual cliente tem mais orçamentos não convertidos?',
            ],
            'sale' => [
                'Quanto vendemos nos últimos 30 dias?',
                'Quais as 5 maiores vendas deste mês?',
                'Quantas vendas estão em rascunho?',
            ],
            'service_order' => [
                'Quantas ordens de serviço estão abertas?',
                'Quais OS estão abertas há mais tempo?',
            ],
            'purchase_order' => [
                'Quanto compramos nos últimos 30 dias?',
                'Quais pedidos de compra ainda não foram recebidos?',
                'Quais fornecedores concentram as compras?',
            ],
            'purchase_quote' => [
                'Quais cotações de compra estão em aberto?',
                'Qual fornecedor aparece em mais cotações?',
            ],
            'ticket' => [
                'Quantos chamados estão abertos?',
                'Quais chamados estão abertos há mais tempo?',
                'Qual cliente abriu mais chamados neste mês?',
            ],
            'shipment' => [
                'Quais envios estão agendados para esta semana?',
                'Quantos envios foram feitos nos últimos 30 dias?',
            ],
            'rental_return' => [
                'Quantos retornos foram registrados nos últimos 30 dias?',
                'Quais retornos ainda estão pendentes?',
            ],
            'sale_return' => [
                'Quantas devoluções de venda tivemos neste mês e quanto somam?',
                'Qual cliente mais devolveu?',
            ],
            'inspection' => [
                'Quais vistorias estão em aberto?',
                'Quantas vistorias foram concluídas nos últimos 30 dias?',
            ],
            'reservation' => [
                'Quais reservas começam nos próximos 7 dias?',
                'Quantas reservas estão ativas?',
            ],
            default => [
                'Quais locações terminam nos próximos 15 dias?',
                'Quanto somam as locações ativas?',
                'Quais locações estão com o fim vencido?',
            ],
        };
    }
}
