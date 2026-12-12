<?php

use App\Models\TaxGroup;
use App\Models\TaxGroupIcmsRule;
use App\Services\Activation\ActivationTaxGroupMatchService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('encontra grupo com CST e alíquota compatíveis', function () {
    withTenant(function () {
        $group = TaxGroup::query()->create([
            'name' => 'ICMS 18%',
            'active' => true,
            'is_default' => false,
        ]);

        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'cst' => '00',
            'rate_percent' => 17.77,
            'branch_id' => null,
        ]);

        $matched = app(ActivationTaxGroupMatchService::class)->findMatchingGroup([
            'cst' => '00',
            'rate' => 17.77,
        ]);

        expect($matched?->id)->toBe($group->id);
    });
});

test('alíquota zero gravada em branco reaproveita o grupo existente', function () {
    withTenant(function () {
        $group = TaxGroup::query()->create([
            'name' => 'ICMS 00 0%',
            'active' => true,
            'is_default' => false,
        ]);

        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'cst' => '00',
            'rate_percent' => null,
            'branch_id' => null,
        ]);

        $service = app(ActivationTaxGroupMatchService::class);

        expect($service->findMatchingGroup(['cst' => '00', 'rate' => 0])?->id)->toBe($group->id)
            ->and($service->findMatchingGroup(['cst' => '00', 'rate' => 7.5]))->toBeNull();
    });
});

test('grupo só de ICMS não cobre proposta com PIS', function () {
    withTenant(function () {
        $group = TaxGroup::query()->create([
            'name' => 'Só ICMS',
            'active' => true,
            'is_default' => false,
        ]);

        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'cst' => '00',
            'rate_percent' => 18,
            'branch_id' => null,
        ]);

        $matched = app(ActivationTaxGroupMatchService::class)->findMatchingGroup([
            'icms' => ['cst' => '00', 'rate_percent' => 18],
            'pis' => ['cst' => '01', 'rate_percent' => 0.65],
        ]);

        expect($matched)->toBeNull();
    });
});
