<?php

use App\Models\ActivationProject;
use App\Services\Activation\ActivationCompanyContextService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('narrativa determinística em testes', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Narrativa',
            'status' => 'collecting',
        ]);

        $report = [
            'company_profile' => [
                'regime_summary' => ['simples_nacional' => 3],
                'indicators' => ['strong_retail' => true],
            ],
            'strategic_insights' => ['narrative_hint' => 'Dica estratégica.'],
            'passivo_dashboard' => ['passivo_sombra' => '0.00'],
        ];

        $narrative = app(ActivationCompanyContextService::class)->build($project, $report);

        expect($narrative['source'])->toBe('deterministic')
            ->and($narrative['text'])->toContain('Leitura para o dono');
    });
});
