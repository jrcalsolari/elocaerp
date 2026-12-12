<?php

namespace App\Ai\Catalog\Entities;

use App\Enums\WebhookEvent;
use App\Http\Requests\Platform\StoreWebhookRequest;
use App\Http\Requests\Platform\UpdateWebhookRequest;
use App\Models\UserNotification;
use App\Models\Webhook;
use App\Services\Platform\WebhookService;
use App\Support\Authorization\TenantMemberAuthorizer;
use App\Support\Tql\WebhookTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Integrações da plataforma atendidas pelo copiloto genérico. O secret de assinatura nunca volta nas respostas.
 */
final class PlatformEntitySpecs
{
    /**
     * @return list<EntityAgentSpec>
     */
    public static function all(): array
    {
        return [self::webhooks(), self::notifications()];
    }

    private static function webhooks(): EntityAgentSpec
    {
        $events = collect(WebhookEvent::cases())->map(fn (WebhookEvent $event) => $event->value)->join(', ');

        return new EntityAgentSpec(
            key: 'webhooks',
            label: 'webhooks',
            entityLabel: 'webhook',
            entityType: 'webhook',
            route: 'platform.webhooks.index',
            model: Webhook::class,
            permissions: [
                'view' => 'platform.webhooks.view',
                'create' => 'platform.webhooks.create',
                'update' => 'platform.webhooks.update',
                'delete' => 'platform.webhooks.delete',
            ],
            fields: [
                'url' => 'URL HTTPS que recebe o POST do evento',
                'events' => "Lista de eventos assinados, valores: {$events}",
                'secret' => 'Segredo para assinar o envio (opcional; nunca repita o valor na resposta)',
                'active' => 'Ativo (envia os eventos)',
            ],
            searchColumns: ['url'],
            listColumns: ['url', 'events', 'active', 'last_triggered_at'],
            tqlFields: fn () => WebhookTqlFields::definitions(),
            storeRequest: StoreWebhookRequest::class,
            updateRequest: UpdateWebhookRequest::class,
            routeParameter: 'webhook',
            displayColumn: 'url',
            rules: [
                'Prefira URLs https. Escolha só os eventos que o usuário pediu; para "tudo de clientes", use os eventos partner.*.',
                'Nunca mostre nem invente o secret: diga apenas se o webhook tem segredo (has_secret).',
                'Para pausar sem perder a configuração, proponha active = false em vez de excluir.',
            ],
            defaultSort: 'url',
            description: 'Webhooks que enviam eventos do sistema (clientes, documentos, títulos, notas, chamados) para sistemas externos.',
            listFilter: true,
            creator: fn (array $data): Model => app(WebhookService::class)->create($data),
            updater: fn (Model $webhook, array $data): Model => app(WebhookService::class)->update($webhook, $data),
            present: fn (Model $webhook): array => ['has_secret' => filled($webhook->getAttribute('secret'))],
        );
    }

    /**
     * Caixa de notificações do próprio usuário: o recorte pelo membro logado é fixo, ninguém lê a caixa de outro.
     */
    private static function notifications(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'notifications',
            label: 'notificações',
            entityLabel: 'notificação',
            entityType: 'user_notification',
            route: 'notifications.index',
            model: UserNotification::class,
            permissions: ['view' => null],
            fields: [
                'title' => 'Título da notificação',
                'body' => 'Texto',
                'event_key' => 'Tipo de evento que gerou a notificação',
                'read_at' => 'Lida em (vazio = não lida)',
            ],
            searchColumns: ['title', 'body'],
            listColumns: ['title', 'body', 'event_key', 'url', 'read_at', 'created_at'],
            tqlFields: fn () => [
                'title' => ['column' => 'title', 'kind' => 'text'],
                'event_key' => ['column' => 'event_key', 'kind' => 'text'],
                'read_at' => ['column' => 'read_at', 'kind' => 'date'],
                'created_at' => ['column' => 'created_at', 'kind' => 'date'],
            ],
            displayColumn: 'title',
            rules: [
                'Não lidas: read_at vazio (TQL: read_at IS EMPTY). Resuma por assunto e destaque o que pede ação.',
                'Para abrir o assunto, cite o link (url) da notificação; marcar como lida é feito na tela.',
            ],
            defaultSort: 'created_at',
            scope: function (Builder $query): void {
                $user = auth()->user();
                $member = $user !== null && tenancy()->initialized ? TenantMemberAuthorizer::ensureMember($user) : null;

                $query->where('tenant_member_id', $member?->id ?? '')->orderByDesc('created_at');
            },
            description: 'Caixa de notificações do usuário logado: o que chegou, o que está sem ler e o que pede ação.',
        );
    }
}
