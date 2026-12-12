<?php

use App\Models\ActivationProject;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Activation\ActivationFiscalAuditService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('auditoria reporta produto sem grupo tributário', function () {
    withTenant(function () {
        $branch = Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $product = Product::query()->create([
            'sku' => 'AUDIT-NO-GROUP',
            'name' => 'Produto sem grupo',
            'unit' => 'UN',
            'status' => 'active',
            'sale_enabled' => true,
            'default_tax_group_id' => null,
        ]);

        $project = ActivationProject::query()->create(['name' => 'Audit unit', 'status' => 'draft']);

        $project->files()->create([
            'original_name' => 'fake.xml',
            'storage_path' => 'activation/tests/fake.xml',
            'sha256' => str_repeat('a', 64),
            'byte_size' => 1,
            'state' => 'effected',
            'normalized' => [
                'document' => ['number' => '1', 'issue_date' => '2025-01-01'],
                'participants' => [
                    'issuer' => ['document' => '00000000000191', 'name' => 'Fornecedor'],
                    'recipient' => ['document' => $branch->document, 'name' => $branch->name, 'address' => ['state' => 'SP']],
                ],
                'items' => [
                    [
                        'item_number' => 1,
                        'description' => $product->name,
                        'barcode' => '',
                        'supplier_code' => 'X1',
                        'ncm' => '82041100',
                        'cfop' => '5102',
                        'total' => '100.00',
                        'taxes' => [
                            ['tax_code' => 'ICMS', 'rate' => '18', 'amount' => '18.00', 'base_amount' => '100'],
                        ],
                        'cst_icms' => '00',
                    ],
                ],
            ],
        ]);

        $audit = app(ActivationFiscalAuditService::class)->auditProject($project);

        expect(collect($audit['findings'])->pluck('code'))->toContain('prerequisite_product');
    });
});
