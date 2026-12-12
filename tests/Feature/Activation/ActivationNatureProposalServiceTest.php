<?php

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationNatureProposalService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('CFOP de saída interestadual vira venda e CFOP de entrada interestadual vira compra', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Naturezas CFOP',
            'status' => 'collecting',
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'nfe.xml',
            'storage_path' => 'activation/test/nfe-cfop.xml',
            'sha256' => hash('sha256', 'cfop-natures'),
            'byte_size' => 100,
            'state' => ActivationFileState::Staged,
            'normalized' => [
                'items' => [
                    ['cfop' => '6404'],
                    ['cfop' => '6404'],
                    ['cfop' => '2202'],
                    ['cfop' => '2202'],
                ],
            ],
        ]);

        app(ActivationNatureProposalService::class)->proposeForProject($project->id);

        $sale = ActivationProposal::query()->where('natural_key', 'nature:6404')->first();
        $purchase = ActivationProposal::query()->where('natural_key', 'nature:2202')->first();

        expect($sale)->not->toBeNull()
            ->and($sale->payload['pattern'])->toBe('sale')
            ->and($sale->payload['direction'])->toBe('outbound')
            ->and($sale->payload['cfop_internal'])->toBeNull()
            ->and($sale->payload['cfop_interstate'])->toBe('6404')
            ->and($purchase)->not->toBeNull()
            ->and($purchase->payload['pattern'])->toBe('purchase')
            ->and($purchase->payload['direction'])->toBe('inbound')
            ->and($purchase->payload['cfop_internal'])->toBeNull()
            ->and($purchase->payload['cfop_interstate'])->toBe('2202');
    });
});
