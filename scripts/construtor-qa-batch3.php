<?php

/**
 * QA batch 3 — re-run previously failing scenarios after availability + proxy fixes.
 * Usage: ./vendor/bin/sail php scripts/construtor-qa-batch3.php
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
        ],
        'timeout_seconds' => 15,
        'is_active' => true,
        'created_by' => $user->id,
    ],
);

echo "Conexão externa: {$connection->id}\n\n";

$scenarios = [
    ['create', 'Cadastro de leads com listagem, formulário, editar e excluir com confirmação', 'ok'],
    ['create', 'Serviços ativos com busca e botão novo serviço', 'expect_impossible'],
    ['create', 'Formulário rápido para cadastrar novo cliente PF', 'ok'],
    ['create', 'Lista de chamados abertos agrupados por prioridade', 'expect_impossible'],
    ['create', 'Indicadores de locação: reservas ativas, envios pendentes, retornos atrasados', 'expect_impossible'],
    ['create', 'Mini CRM: leads com botão novo, form oculto, editar e excluir com confirmação', 'ok'],
    ['create', "Liste posts da conexão externa JSONPlaceholder (id {$connection->id}) em tabela com título e corpo", 'external'],
    ['create', 'Botão que abre a documentação Laravel em nova aba via construtorOpenUrl', 'external_link'],
];

$results = [];
$page = null;

foreach ($scenarios as $index => [$mode, $message, $tag]) {
    $num = $index + 1;

    if ($mode === 'create') {
        $page = $studio->createPage($user, 'QA3 '.mb_substr($message, 0, 35));
    }

    echo "[{$num}/".count($scenarios)."] [{$tag}] {$message}\n";
    $start = microtime(true);

    try {
        $result = $studio->processMessage($page, $user, $message);
        $elapsed = round(microtime(true) - $start, 1);
        $applied = ($result['applied'] ?? false) === true;
        $impossible = ($result['impossible'] ?? false) === true;
        $files = $page->fresh('files')->files->count();
        $source = $page->fresh('files')->files->first()?->content ?? '';

        $externalOk = true;
        if ($tag === 'external' && $applied) {
            $externalOk = str_contains($source, 'normalizeListResponse')
                || str_contains($source, '.data')
                || str_contains($source, 'proxy');
        }

        $verdict = match (true) {
            $tag === 'expect_impossible' && ($impossible || ! $applied) => 'OK_REFUSE',
            $tag === 'expect_impossible' && $applied => 'FAIL_SHOULD_REFUSE',
            $tag === 'external' && $applied && ! $externalOk => 'FAIL',
            $applied && $files > 0 => 'OK',
            default => 'FAIL',
        };

        $results[] = compact('num', 'tag', 'verdict', 'elapsed', 'files', 'message') + [
            'assistant' => mb_substr($result['assistantMessage'] ?? '', 0, 140),
            'impossible' => $impossible,
        ];

        echo "  → {$verdict} ({$elapsed}s) files={$files} impossible=".($impossible ? 'yes' : 'no')."\n";
        if (in_array($verdict, ['FAIL', 'FAIL_SHOULD_REFUSE'], true)) {
            echo '  → '.($result['assistantMessage'] ?? '')."\n";
        }
    } catch (Throwable $e) {
        $results[] = ['num' => $num, 'tag' => $tag, 'verdict' => 'ERROR', 'message' => $message, 'assistant' => $e->getMessage()];
        echo '  → ERROR: '.$e->getMessage()."\n";
    }
}

$ok = count(array_filter($results, fn ($r) => in_array($r['verdict'] ?? '', ['OK', 'OK_REFUSE', 'OK_BLOCK'], true)));

echo "\n=== RESUMO QA3 ===\n";
echo "Passou: {$ok}/".count($scenarios)."\n\n";

foreach ($results as $r) {
    printf(
        "#%02d [%s] %ss files=%s | %s\n  %s\n",
        $r['num'],
        $r['verdict'] ?? '?',
        $r['elapsed'] ?? '-',
        $r['files'] ?? '-',
        mb_substr($r['message'] ?? '', 0, 55),
        $r['assistant'] ?? '',
    );
}

exit($ok === count($scenarios) ? 0 : 1);
