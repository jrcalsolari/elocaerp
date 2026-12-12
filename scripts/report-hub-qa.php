<?php

/**
 * QA batch — todos os relatórios do Report Hub.
 * Usage: ./vendor/bin/sail php scripts/report-hub-qa.php
 */

use App\Models\Tenant;
use App\Models\User;
use App\Reports\ReportCatalog;
use App\Reports\ReportRunner;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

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

Auth::login($user);

/** @var ReportRunner $runner */
$runner = app(ReportRunner::class);

$widePeriod = [
    'date_from' => '2020-01-01',
    'date_to' => '2030-12-31',
    'per_page' => 500,
    'columns' => [],
];

$passed = 0;
$failed = [];

foreach (ReportCatalog::all() as $definition) {
    $filters = $widePeriod;

    if (ReportCatalog::filterKind($definition) === 'birth_month') {
        unset($filters['date_from'], $filters['date_to']);
        $filters['birth_month'] = 9;
    } elseif (! ReportCatalog::usesPeriodFilter($definition)) {
        unset($filters['date_from'], $filters['date_to']);
    }

    $line = $definition->id;

    try {
        $result = $runner->run($definition->id, $filters);

        if ($result->columns === []) {
            throw new RuntimeException('colunas vazias');
        }

        $count = $result->totals['count'] ?? count($result->rows);
        echo "OK  {$line} — {$result->label} ({$count} registros)\n";
        $passed++;
    } catch (Throwable $e) {
        echo "FAIL {$line} — {$e->getMessage()}\n";
        $failed[] = $definition->id;
    }
}

$total = count(ReportCatalog::all());
echo "\nRunner: {$passed}/{$total} OK\n";

if ($failed !== []) {
    echo 'Falhas runner: '.implode(', ', $failed)."\n";
    exit(1);
}

exit(0);
