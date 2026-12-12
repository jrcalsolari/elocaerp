<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ProductLabelCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ProductLabelScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'product-labels';
    }

    public function label(): string
    {
        return 'Etiquetas';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de etiquetas de produto — cria modelos com medidas/colunas, '
            .'ajusta o designer (texto, código de barras, QR, imagem) e altera ou exclui modelos existentes. '
            .'Passe product_label_id quando a conversa for sobre um modelo específico.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'settings.product-labels.index',
        ];

        if (! empty($params['product_label_id'])) {
            $incoming['product_label_id'] = $params['product_label_id'];
        }

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return ProductLabelCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        if ($context->route === 'settings.product-labels.studio') {
            return [
                'Adicione código de barras do SKU na base',
                'Coloque o nome do produto no topo em negrito',
                'Inclua QR com o GTIN no canto direito',
                'Redesenhe de forma compacta para térmica',
            ];
        }

        return [
            'Crie uma etiqueta térmica 50×30 com nome, SKU e código de barras',
            'Modelo Pimaco 6180 com nome e preço',
            'Liste os modelos que já existem',
        ];
    }
}
