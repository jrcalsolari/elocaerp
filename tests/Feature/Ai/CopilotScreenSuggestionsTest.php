<?php

use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('listagem de conversas devolve o agente da tela com sugestões de pedidos', function () {
    $response = $this->getJson(route('ai.chat.conversations.index', [
        'context' => ['route' => 'products.index'],
    ]));

    $response->assertOk()
        ->assertJsonPath('agent.key', 'products')
        ->assertJsonPath('agent.label', 'Produtos');

    expect($response->json('agent.suggestions'))->toBeArray()->not->toBeEmpty();
});

test('sugestões de parceiros variam conforme o papel da tela', function () {
    $clients = $this->getJson(route('ai.chat.conversations.index', [
        'context' => ['route' => 'partners.clients.index', 'partner_role' => 'clients'],
    ]))->assertOk()->json('agent.suggestions');

    $suppliers = $this->getJson(route('ai.chat.conversations.index', [
        'context' => ['route' => 'partners.suppliers.index', 'partner_role' => 'suppliers'],
    ]))->assertOk()->json('agent.suggestions');

    expect($clients)->toContain('Cadastrar cliente pelo CNPJ')
        ->and($suppliers)->toContain('Cadastrar fornecedor pelo CNPJ');
});

test('tela sem agente de parceiros não herda sugestões de parceiros pelo fallback', function () {
    $summary = app(ScreenAgentRegistry::class)->summaryForContext(
        AiAssistantContext::fromArray(['route' => 'settings.print-layouts.studio']),
    );

    expect($summary['suggestions'] ?? [])->toBe([]);
});

test('toda definição que oferece sugestões devolve uma lista de textos', function () {
    $registry = app(ScreenAgentRegistry::class);

    collect($registry->all())
        ->filter(fn ($definition) => $definition instanceof ProvidesScreenSuggestions)
        ->each(function (ProvidesScreenSuggestions $definition, string $key) {
            $suggestions = $definition->suggestions(AiAssistantContext::fromArray(['route' => "{$key}.index"]));

            expect($suggestions)->toBeArray()->each->toBeString();
        });
});
