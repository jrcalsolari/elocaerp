<?php

/**
 * Batch QA for Construtor codegen pipeline (tenant demo).
 * Usage: ./vendor/bin/sail php scripts/construtor-qa-batch.php
 */

use App\Models\Tenant;
use App\Models\User;
use App\Services\Construtor\ConstrutorStudioService;
use Illuminate\Contracts\Console\Kernel;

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

/** @var ConstrutorStudioService $studio */
$studio = app(ConstrutorStudioService::class);

$scenarios = [
    ['create', 'Dashboard de clientes com total, ativos, inativos, PF, PJ e gráfico por origem', 'ok'],
    ['refine', 'adicione gráfico de barras por UF', 'refine'],
    ['create', 'Cadastro de leads com listagem, formulário, editar e excluir com confirmação', 'ok'],
    ['create', 'Listagem de produtos com filtro por nome e tabela paginada', 'ok'],
    ['create', 'Painel de contas a receber em aberto com total e tabela', 'ok'],
    ['create', 'Orçamentos pendentes de aprovação com filtros por cliente', 'ok'],
    ['create', 'Equipamentos disponíveis para locação hoje', 'ok'],
    ['create', 'Dashboard financeiro com contas a receber e a pagar lado a lado', 'ok'],
    ['create', 'Lista de chamados abertos agrupados por prioridade', 'expect_impossible'],
    ['create', 'Vendas do mês com gráfico de linha por dia', 'ok'],
    ['create', 'Cadastro de fornecedores com CNPJ e telefone', 'ok'],
    ['create', 'Serviços ativos com busca e botão novo serviço', 'expect_impossible'],
    ['create', 'Contratos vencendo nos próximos 30 dias', 'ok'],
    ['create', 'Métricas de parceiros: total, PF, PJ e estrangeiros', 'ok'],
    ['create', 'Tabela de usuários ativos com e-mail e perfil', 'ok'],
    ['create', 'Indicadores de locação: reservas ativas, envios pendentes, retornos atrasados', 'expect_impossible'],
    ['create', 'Gráfico de barras: top 5 clientes por faturamento', 'ok'],
    ['create', 'Formulário rápido para cadastrar novo cliente PF', 'ok'],
    ['create', 'Painel comercial: orçamentos, vendas e devoluções do mês', 'ok'],
    ['create', 'integração com WhatsApp para enviar mensagens', 'expect_impossible'],
];

$results = [];
$page = null;

foreach ($scenarios as $index => [$mode, $message, $tag]) {
    $num = $index + 1;

    if ($mode === 'create') {
        $page = $studio->createPage($user, 'QA '.substr($message, 0, 40));
    }

    if ($page === null) {
        $results[] = ['num' => $num, 'verdict' => 'SKIP', 'prompt' => $message];

        continue;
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
            $tag === 'expect_impossible' && $applied => 'FAIL_SHOULD_REFUSE',
            $applied && $files > 0 => 'OK',
            default => 'FAIL',
        };

        $results[] = [
            'num' => $num,
            'verdict' => $verdict,
            'files' => $files,
            'message' => mb_substr($result['assistantMessage'] ?? '', 0, 120),
            'errors' => implode(' | ', array_slice($result['errors'] ?? [], 0, 2)),
            'elapsed' => $elapsed,
            'prompt' => mb_substr($message, 0, 60),
        ];

        echo "  → {$verdict} ({$elapsed}s) files={$files}\n";
        if (in_array($verdict, ['FAIL', 'FAIL_SHOULD_REFUSE'], true)) {
            echo '  → '.($result['assistantMessage'] ?? '')."\n";
        }
    } catch (Throwable $e) {
        $results[] = ['num' => $num, 'verdict' => 'ERROR', 'message' => $e->getMessage(), 'prompt' => $message];
        echo '  → ERROR: '.$e->getMessage()."\n";
    }
}

echo "\n=== RESUMO ===\n";
$ok = count(array_filter($results, fn ($r) => in_array($r['verdict'] ?? '', ['OK', 'OK_REFUSE'], true)));
echo "Passou: {$ok}/".count($scenarios)."\n\n";

foreach ($results as $r) {
    if (! isset($r['num'])) {
        continue;
    }
    printf(
        "#%02d [%s] %ss files=%s | %s\n  %s\n",
        $r['num'],
        $r['verdict'] ?? '?',
        $r['elapsed'] ?? '-',
        $r['files'] ?? '-',
        $r['prompt'] ?? '',
        $r['message'] ?? ($r['errors'] ?? ''),
    );
}

exit($ok === count($scenarios) ? 0 : 1);
