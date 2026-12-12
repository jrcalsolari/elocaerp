<?php

use App\Services\Activation\ActivationProjectAdvisorService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('advisor retorna recomendações para projeto vazio', function () {
    withTenant(function () {
        $project = app(ActivationProjectService::class)->create(['name' => 'Advisor'], auth()->id());
        $notes = app(ActivationProjectAdvisorService::class)->recommendations($project);

        expect($notes)->not->toBeEmpty()
            ->and($notes[0])->toHaveKeys(['tone', 'title', 'body']);
    });
});
