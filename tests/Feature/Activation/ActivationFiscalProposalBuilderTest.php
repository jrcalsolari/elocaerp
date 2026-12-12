<?php

use App\Enums\ActivationProposalKind;
use App\Models\ActivationProject;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Services\Activation\ActivationFiscalProposalBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('builder ignora achados agregados de pré-requisito', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create(['name' => 'Builder']);

        $count = app(ActivationFiscalProposalBuilder::class)->buildFromFindings($project, [
            [
                'id' => (string) Str::uuid(),
                'code' => 'prerequisite_product',
                'phase' => 'aggregate',
                'severity' => 'info',
                'title' => 'Produtos pendentes',
                'message' => 'Aprove cadastros.',
            ],
        ]);

        expect($count)->toBe(0)
            ->and($project->proposals()->where('kind', ActivationProposalKind::FiscalFinding)->count())->toBe(0);
    });
});

test('builder sugere criar grupo e vínculo quando não há match', function () {
    withTenant(function () {
        TaxGroup::query()->where('is_default', true)->update(['is_default' => false]);

        $project = ActivationProject::query()->create(['name' => 'Builder TG']);
        $product = Product::query()->create([
            'name' => 'Item teste',
            'sku' => 'SKU-TG-1',
            'active' => true,
        ]);

        $count = app(ActivationFiscalProposalBuilder::class)->buildFromFindings($project, [
            [
                'id' => (string) Str::uuid(),
                'code' => 'missing_tax_group',
                'xml' => [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'cst' => '60',
                    'rate' => 11.5,
                ],
            ],
        ]);

        expect($count)->toBe(2)
            ->and($project->proposals()->where('kind', ActivationProposalKind::TaxGroupCreate)->count())->toBe(1)
            ->and($project->proposals()->where('kind', ActivationProposalKind::ProductTaxGroup)->count())->toBe(1);
    });
});
