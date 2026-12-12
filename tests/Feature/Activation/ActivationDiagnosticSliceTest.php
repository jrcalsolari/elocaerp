<?php

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('diagnostic slice products pagina via inertia workspace', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Slice'], auth()->id());

    $products = [];
    for ($i = 0; $i < 25; $i++) {
        $products[] = [
            'label' => "Produto {$i}",
            'total' => (string) (100 + $i),
        ];
    }

    $project->update([
        'fiscal_analysis_status' => 'completed',
        'fiscal_analysis_report' => [
            'emission_dashboard' => ['note_count' => 1],
            'item_analytics' => ['top' => ['products' => $products]],
            'post_collection' => ['tax_matrix' => ['matrix' => []]],
        ],
    ]);

    ActivationFile::query()->create([
        'activation_project_id' => $project->id,
        'original_name' => 'ok.xml',
        'storage_path' => "activation/{$project->id}/ok.xml",
        'sha256' => hash('sha256', 'slice-ok'),
        'byte_size' => 100,
        'state' => ActivationFileState::Effected,
    ]);

    $response = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'workspace_tab' => 'diagnostico',
        'diagnostic_slice' => 'products',
        'diagnostic_page' => 1,
        'diagnostic_per_page' => 10,
    ]);

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('diagnosticSlice.data', 10)
            ->where('diagnosticSlice.total', 25)
            ->where('diagnosticFilters.slice', 'products'));
});
