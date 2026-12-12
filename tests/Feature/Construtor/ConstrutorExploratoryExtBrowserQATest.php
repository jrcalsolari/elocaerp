<?php

/**
 * Provisiona telas ext (E01–E12) com schema + codegen e valida preview.
 */

use App\Construtor\Support\ExtBrowserQaProvisioner;
use App\Models\User;

require_once __DIR__.'/../../Support/ConstrutorExploratoryQaCatalog.php';
require_once __DIR__.'/../../Support/ConstrutorSchemaTestHelpers.php';

beforeEach(function () {
    config(['construtor.default_render_mode' => 'codegen', 'ai.providers.openai.key' => null]);
    $this->admin = User::query()->where('email', 'admin@gestaohub.test')->first()
        ?? User::factory()->create(['email' => 'admin@gestaohub.test']);
    actingAsTenantUser($this->admin);

    cleanupConstrutorSchemaArtifacts();

    $this->provisioner = app(ExtBrowserQaProvisioner::class);
});

/**
 * @return array<int, array{0: string, 1: string, 2: string}>
 */
function construtorExtBrowserDataset(): array
{
    return collect(construtorExploratoryExtBrowserQaCatalog())
        ->map(fn (array $row) => [$row['id'], $row['label'], $row['wave']])
        ->values()
        ->all();
}

it('ext browser qa screen provisions schema and renders valid preview', function (string $screenId, string $label, string $wave) {
    $suffix = substr(md5($screenId.microtime(true)), 0, 8);
    $result = $this->provisioner->provision($screenId, $this->admin, false, $suffix);
    $page = $result['page'];

    expect($result['applied'])->toBeTrue("{$screenId}: provision failed");

    $this->get(route('construtor.studio.show', $page))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->component('Construtor/Studio'));

    $this->get(route('construtor.studio.preview-status', $page))
        ->assertOk()
        ->assertJsonPath('valid', true);

    $module = $this->get(route('construtor.studio.preview-module', $page));
    $module->assertOk()
        ->assertHeader('content-type', 'application/javascript; charset=utf-8');
    expect($module->getContent())->toContain('export');

    $logPath = storage_path('app/construtor-exploratory-qa-results.json');
    $log = is_readable($logPath) ? json_decode((string) file_get_contents($logPath), true) : ['screens' => []];
    if (! is_array($log)) {
        $log = ['screens' => []];
    }
    $log['screens']['ext_'.$screenId] = [
        'status' => 'pass',
        'wave' => $wave,
        'slug' => $page->slug,
        'label' => $label,
        'studio_show' => route('construtor.studio.show', $page, false),
        'ext_slugs' => $result['slugs'],
        'checked_at' => now()->toIso8601String(),
    ];
    file_put_contents($logPath, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $page->forceDelete();
})->with(construtorExtBrowserDataset());
