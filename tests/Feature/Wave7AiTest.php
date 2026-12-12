<?php

use App\Ai\Agents\PartnerCopilotAgent;
use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiChatService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'admin@gestaohub.test')->first()
        ?? User::factory()->create();

    if (! tenancy()->initialized) {
        $tenant = Tenant::query()->find('demo');

        if ($tenant) {
            tenancy()->initialize($tenant);
        }
    }

    if (! $user->hasRole('admin')) {
        $user->assignRole('admin');
    }

    test()->actingAs($user);
});

test('onda 7: página /ai/chat não existe e a API de conversas permanece', function () {
    actingAsTenantUser();

    $this->get('/ai/chat')->assertStatus(405);
    $this->getJson(route('ai.chat.conversations.index'))->assertOk();
});

test('onda 7: action registry contém ações de parceiros', function () {
    $registry = app(AiChatService::class)->registry();
    $names = collect($registry)->pluck('name');

    expect($names)->toContain('lookup_partners', 'create_partner', 'get_partner_insights');
});

test('onda 7: streaming stub responde event-stream', function () {
    actingAsTenantUser();

    $response = $this->get(route('ai.chat.stream'));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/event-stream');
});

test('onda 7: canal broadcast AI autoriza dono da conversa', function () {
    actingAsTenantUser();
    $user = auth()->user();

    $conversation = AiConversation::query()->create([
        'user_id' => $user->id,
        'title' => 'Teste canal',
    ]);

    $response = $this->postJson('/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-tenant.'.tenant('id').'.ai.'.$conversation->uuid,
    ]);

    $response->assertOk();
});

test('onda 7: chat store aceita json', function () {
    actingAsTenantUser();

    PartnerCopilotAgent::fake(['Posso ajudar com parceiros.']);

    $response = $this->postJson(route('ai.chat.store'), [
        'message' => 'Olá',
        'context' => ['route' => 'partners.clients.index', 'partner_role' => 'clients'],
    ]);

    $response->assertOk();
    expect($response->json('conversation.messages'))->not->toBeEmpty()
        ->and($response->json('conversation.title'))->toBe('Olá');
});

test('onda 7: título da conversa vem da primeira mensagem do usuário', function () {
    actingAsTenantUser();

    PartnerCopilotAgent::fake(['Posso ajudar.']);

    $this->postJson(route('ai.chat.store'), [
        'message' => 'Quantos clientes ativos existem no cadastro?',
        'context' => ['route' => 'partners.clients.index', 'partner_role' => 'clients'],
    ])->assertOk();

    $conversation = AiConversation::query()->latest()->first();

    expect($conversation?->title)->toBe('Quantos clientes ativos existem no cadastro?');
});
