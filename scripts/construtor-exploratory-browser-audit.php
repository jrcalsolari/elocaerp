<?php

/**
 * Audita preview-module das telas exploratórias no tenant demo (pós-provisionamento).
 *
 * Uso: ./vendor/bin/sail php scripts/construtor-exploratory-browser-audit.php
 */

use App\Models\ConstrutorPage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Construtor\ConstrutorPreviewService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$manifestPath = storage_path('tenantdemo/app/construtor-exploratory-demo-manifest.json');

if (! is_readable($manifestPath)) {
    fwrite(STDERR, "Execute primeiro: scripts/construtor-exploratory-provision.php\n");
    exit(1);
}

$manifest = json_decode((string) file_get_contents($manifestPath), true);
$screens = $manifest['screens'] ?? [];

$tenant = Tenant::query()->find('demo');
tenancy()->initialize($tenant);

$user = User::query()->where('email', 'admin@gestaohub.test')->first();
Auth::login($user);

$preview = app(ConstrutorPreviewService::class);
$results = ['audited_at' => now()->toIso8601String(), 'screens' => []];
$failures = 0;

foreach ($screens as $screenId => $row) {
    if (($row['status'] ?? '') !== 'pass') {
        continue;
    }

    $page = ConstrutorPage::query()->where('slug', $row['slug'])->with('files')->first();

    if ($page === null) {
        $results['screens'][$screenId] = ['status' => 'fail', 'reason' => 'page_not_found'];
        $failures++;

        continue;
    }

    $validation = $preview->validateForPreview($page);
    $bundle = $preview->bundleForPreview($preview->filesMap($page));
    $ok = ($validation['valid'] ?? false) && ($bundle['success'] ?? false) && ($bundle['bundle'] ?? '') !== '';

    $results['screens'][$screenId] = [
        'status' => $ok ? 'pass' : 'fail',
        'slug' => $page->slug,
        'published' => url('/construtor/p/'.$page->slug),
        'bundle_bytes' => strlen((string) ($bundle['bundle'] ?? '')),
        'errors' => $bundle['errors'] ?? $validation['errors'] ?? [],
    ];

    if (! $ok) {
        $failures++;
        fwrite(STDERR, "[{$screenId}] falhou compile/preview\n");
    } else {
        echo "[{$screenId}] OK ({$results['screens'][$screenId]['bundle_bytes']} bytes)\n";
    }
}

$out = storage_path('tenantdemo/app/construtor-exploratory-browser-audit.json');
$appCopy = storage_path('app/construtor-exploratory-browser-audit.json');
@mkdir(dirname($out), 0775, true);
@mkdir(dirname($appCopy), 0775, true);
$encoded = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents($out, $encoded);
file_put_contents($appCopy, $encoded);

echo "\nAudit: {$out} — falhas: {$failures}/".count($results['screens'])."\n";

exit($failures > 0 ? 1 : 0);
