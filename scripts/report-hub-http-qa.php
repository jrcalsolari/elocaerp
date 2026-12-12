<?php

/**
 * HTTP QA — export xlsx/pdf e print HTML para todos os relatórios do hub.
 * Usage: ./vendor/bin/sail php scripts/report-hub-http-qa.php
 */

use App\Http\Controllers\Platform\ReportHubController;
use App\Models\Tenant;
use App\Models\User;
use App\Reports\ReportCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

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

/** @var ReportHubController $controller */
$controller = app(ReportHubController::class);

$widePeriod = [
    'date_from' => '2020-01-01',
    'date_to' => '2030-12-31',
];

$passed = 0;
$failed = [];

foreach (ReportCatalog::all() as $definition) {
    $query = $widePeriod;

    if (ReportCatalog::filterKind($definition) === 'birth_month') {
        unset($query['date_from'], $query['date_to']);
        $query['birth_month'] = 9;
    } elseif (! ReportCatalog::usesPeriodFilter($definition)) {
        unset($query['date_from'], $query['date_to']);
    }

    $line = $definition->id;
    $errors = [];

    foreach (['xlsx', 'pdf'] as $format) {
        try {
            $request = Request::create("/platform/report-hub/export/{$line}", 'GET', array_merge($query, ['format' => $format]));
            $request->setUserResolver(fn () => $user);
            $response = $controller->export($request, $line);

            $contentType = $response->headers->get('Content-Type', '');
            $expected = $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'application/pdf';

            if (! str_contains($contentType, explode('/', $expected)[1])) {
                $errors[] = "export-{$format}: content-type={$contentType}";
            }
        } catch (Throwable $e) {
            $errors[] = "export-{$format}: {$e->getMessage()}";
        }
    }

    try {
        $request = Request::create("/platform/report-hub/print/{$line}", 'GET', $query);
        $request->setUserResolver(fn () => $user);
        $response = $controller->print($request, $line);
        $html = $response instanceof View
            ? $response->render()
            : ($response->getContent() ?? '');

        if (! str_contains($html, '<html')) {
            $errors[] = 'print: HTML inválido';
        }
    } catch (Throwable $e) {
        $errors[] = "print: {$e->getMessage()}";
    }

    if ($errors === []) {
        echo "OK  {$line}\n";
        $passed++;
    } else {
        echo "FAIL {$line} — ".implode('; ', $errors)."\n";
        $failed[] = $line;
    }
}

$total = count(ReportCatalog::all());
echo "\nHTTP export/print: {$passed}/{$total} OK\n";

if ($failed !== []) {
    echo 'Falhas: '.implode(', ', $failed)."\n";
    exit(1);
}

exit(0);
