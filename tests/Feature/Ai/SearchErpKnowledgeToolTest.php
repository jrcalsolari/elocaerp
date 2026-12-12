<?php

use App\Ai\Support\Knowledge\ErpKnowledgeBase;
use App\Ai\Tools\Cockpit\SearchErpKnowledgeTool;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('menu real do ERP é indexado com o caminho completo', function () {
    $menu = app(ErpKnowledgeBase::class)->menuEntries();

    expect($menu)->toContain('Atendimentos › Chamados')
        ->and($menu)->toContain('Operação › Logística › Retornos de locação')
        ->and($menu)->toContain('Cadastros › Parceiros › Clientes');
});

test('busca encontra a tela e a documentação usando sinônimos do usuário', function () {
    $payload = json_decode((string) app(SearchErpKnowledgeTool::class)->handle(new Request([
        'query' => 'como faço para devolver um equipamento locado',
    ])), true);

    expect($payload['menu'])->toContain('Operação › Logística › Retornos de locação')
        ->and($payload['sections'])->not->toBeEmpty();
});

test('pergunta sobre estados de locação traz a seção de estados', function () {
    $payload = app(ErpKnowledgeBase::class)->search('quais os status de uma locação', 3);

    expect(collect($payload['sections'])->pluck('title')->implode(' | '))->toContain('Locação')
        ->and($payload['sections'][0]['source'])->toBe('05-estados-e-transicoes.md');
});

test('consulta vazia é rejeitada', function () {
    $payload = json_decode((string) app(SearchErpKnowledgeTool::class)->handle(new Request(['query' => ' '])), true);

    expect($payload)->toHaveKey('error');
});
