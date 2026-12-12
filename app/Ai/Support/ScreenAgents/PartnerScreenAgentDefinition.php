<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\PartnerCopilotAgent;
use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Enums\PartnerRoleKind;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class PartnerScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'partners';
    }

    public function label(): string
    {
        return 'Parceiros';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de parceiros — cadastro, alteração, exclusão e consulta de clientes, fornecedores, '
            .'transportadoras, leads e demais papéis. Usa o mesmo fluxo e schema da listagem de parceiros no ERP. '
            .'Passe partner_role quando souber o papel: clients, suppliers, carriers, leads, employees, '
            .'representatives.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $role = PartnerRoleKind::tryFrom((string) ($params['partner_role'] ?? ''));

        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => $role?->indexRoute() ?? 'partners.index',
        ];

        if ($role) {
            $incoming['partner_role'] = $role->value;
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
        return PartnerCopilotAgent::make(
            user: $user,
            context: $context,
            catalog: app(PartnerFieldCatalog::class),
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        if (! $context->partnerRole && ! str_starts_with((string) $context->route, 'partners.')) {
            return [];
        }

        return match ($context->partnerRole) {
            PartnerRoleKind::Client => [
                'Cadastrar cliente pelo CNPJ',
                'Quantas locações tem o cliente X?',
                'Filtrar clientes inativos',
            ],
            PartnerRoleKind::Supplier => [
                'Cadastrar fornecedor pelo CNPJ',
                'Quantas compras tem o fornecedor Y?',
            ],
            PartnerRoleKind::Lead => [
                'Cadastrar lead com nome e telefone',
            ],
            default => [
                'Buscar parceiro pelo nome',
                'Cadastrar parceiro consultando CNPJ',
                'Filtrar parceiros inativos',
            ],
        };
    }
}
