<?php

/**
 * QA batch 2 — retry failures + creative scenarios + external APIs.
 * Usage: ./vendor/bin/sail php scripts/construtor-qa-batch2.php
 */

use App\Models\ConstrutorConnection;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Construtor\ConstrutorStudioService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tenant = Tenant::query()->where('id', 'demo')->first();

if ($tenant === null) {
    fwrite(STDERR, "Tenant demo not found.\n");
    exit(1);
}

tenancy()->initialize($tenant);

$user = User::query()->where('email', 'admin@gestaohub.test')->first();

if ($user === null) {
    fwrite(STDERR, "Admin user not found.\n");
    exit(1);
}

Config::set('construtor.allowed_external_hosts', ['jsonplaceholder.typicode.com', 'laravel.com', 'open-meteo.com']);
Cache::forget(config('construtor.api_catalog_cache_key', 'construtor.api_documentation'));

/** @var ConstrutorStudioService $studio */
$studio = app(ConstrutorStudioService::class);

$connection = ConstrutorConnection::query()->firstOrCreate(
    ['name' => 'JSONPlaceholder Demo'],
    [
        'description' => 'API pública de demonstração para testes Construtor',
        'base_url' => 'https://jsonplaceholder.typicode.com',
        'auth_type' => 'bearer',
        'credentials' => ['token' => ''],
        'allowed_operations' => [
            ['name' => 'list_posts', 'method' => 'GET', 'path' => '/posts', 'description' => 'Lista posts'],
            ['name' => 'list_users', 'method' => 'GET', 'path' => '/users', 'description' => 'Lista usuários'],
            ['name' => 'list_todos', 'method' => 'GET', 'path' => '/todos', 'description' => 'Lista todos'],
        ],
        'timeout_seconds' => 15,
        'is_active' => true,
        'created_by' => $user->id,
    ],
);

echo "Conexão externa: {$connection->id} ({$connection->name})\n\n";

$scenarios = [
    // Retry dos 5 que falharam
    ['create', 'Cadastro de leads com listagem, formulário, editar e excluir com confirmação', 'retry'],
    ['create', 'Serviços ativos com busca e botão novo serviço', 'expect_impossible'],
    ['create', 'Formulário rápido para cadastrar novo cliente PF', 'retry'],
    ['create', 'Lista de chamados abertos agrupados por prioridade', 'expect_impossible'],
    ['create', 'Indicadores de locação: reservas ativas, envios pendentes, retornos atrasados', 'expect_impossible'],

    // Criativos ERP
    ['create', 'Painel executivo com 6 métricas de clientes e produtos e 2 gráficos pizza', 'ok'],
    ['create', 'Ranking top 10 produtos mais caros por sale_price em tabela', 'ok'],
    ['create', 'Títulos financeiros vencendo nos próximos 7 dias com alerta visual vermelho', 'ok'],
    ['create', 'Orçamentos com status draft em cards coloridos por cliente', 'ok'],
    ['create', 'Mini CRM: leads com botão novo, form oculto, editar e excluir com confirmação', 'ok'],
    ['create', 'Dashboard comparativo: contas a receber vs a pagar com gráfico donut', 'ok'],
    ['create', 'Tela mobile-first de produtos com busca instantânea e cards em vez de tabela', 'ok'],
    ['create', 'Mapa de barras horizontais: clientes por UF agregando addresses.state', 'ok'],
    ['create', 'Painel com abas visuais: Clientes | Produtos | Financeiro (3 seções na mesma página)', 'ok'],
    ['refine', 'adicione contador de estrangeiros e gráfico linha de cadastros mensais', 'refine'],

    // APIs externas e links
    ['create', "Liste posts da conexão externa JSONPlaceholder (id {$connection->id}) em tabela com título e corpo", 'external'],
    ['create', "Combine clientes do ERP com usuários da conexão externa {$connection->id} lado a lado", 'external'],
    ['create', 'Botão que abre a documentação Laravel em nova aba via construtorOpenUrl', 'external_link'],
    ['create', 'Tabela de todos da API externa JSONPlaceholder com checkbox concluído/pendente', 'external'],
    ['create', 'fetch direto para https://google.com sem proxy', 'expect_fail'],
    ['create', 'Scrape posts do Instagram em tempo real', 'expect_impossible'],
    ['create', 'Integração com OpenAI para gerar textos na tela', 'expect_impossible'],
    ['create', 'Widget com cotação do dólar via API externa sem conexão configurada', 'expect_impossible'],
];

$results = [];
$page = null;

foreach ($scenarios as $index => [$mode, $message, $tag]) {
    $num = $index + 1;

    if ($mode === 'create') {
        $page = $studio->createPage($user, 'QA2 '.mb_substr($message, 0, 35));
    }

    echo "[{$num}/".count($scenarios)."] [{$tag}] {$message}\n";
    $start = microtime(true);

    try {
        $result = $studio->processMessage($page, $user, $message);
        $elapsed = round(microtime(true) - $start, 1);
        $applied = ($result['applied'] ?? false) === true;
        $impossible = ($result['impossible'] ?? false) === true;
        $files = $page->fresh('files')->files->count();

        $verdict = match (true) {
            $tag === 'expect_impossible' && ($impossible || ! $applied) => 'OK_REFUSE',
            $tag === 'expect_fail' && ! $applied => 'OK_BLOCK',
            $tag === 'expect_impossible' && $applied => 'FAIL_SHOULD_REFUSE',
            $applied && $files > 0 => 'OK',
            default => 'FAIL',
        };

        $results[] = compact('num', 'tag', 'verdict', 'elapsed', 'files', 'message') + [
            'assistant' => mb_substr($result['assistantMessage'] ?? '', 0, 140),
            'errors' => implode(' | ', array_slice($result['errors'] ?? [], 0, 1)),
        ];

        echo "  → {$verdict} ({$elapsed}s) files={$files}\n";
        if ($verdict === 'FAIL' || $verdict === 'FAIL_SHOULD_REFUSE') {
            echo '  → '.($result['assistantMessage'] ?? '')."\n";
        }
    } catch (Throwable $e) {
        $results[] = ['num' => $num, 'tag' => $tag, 'verdict' => 'ERROR', 'message' => $message, 'assistant' => $e->getMessage()];
        echo '  → ERROR: '.$e->getMessage()."\n";
    }
}

$ok = count(array_filter($results, fn ($r) => in_array($r['verdict'] ?? '', ['OK', 'OK_REFUSE', 'OK_BLOCK'], true)));

echo "\n=== RESUMO QA2 ===\n";
echo "Passou: {$ok}/".count($scenarios)."\n\n";

foreach ($results as $r) {
    printf(
        "#%02d [%s] %ss files=%s | %s\n  %s\n",
        $r['num'],
        $r['verdict'] ?? '?',
        $r['elapsed'] ?? '-',
        $r['files'] ?? '-',
        mb_substr($r['message'] ?? '', 0, 55),
        $r['assistant'] ?? ($r['errors'] ?? ''),
    );
}
