<?php

namespace Database\Seeders;

use App\Models\OperationNature;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Models\TaxGroupCofinsRule;
use App\Models\TaxGroupIbsCbsRule;
use App\Models\TaxGroupIcmsRule;
use App\Models\TaxGroupPisRule;
use Illuminate\Database\Seeder;

class FiscalSeeder extends Seeder
{
    public function run(): void
    {
        $defaultGroup = TaxGroup::query()->firstOrCreate(
            ['name' => 'Tributação padrão'],
            [
                'is_default' => true,
                'description' => 'Grupo tributário padrão do tenant',
                'active' => true,
            ]
        );

        TaxGroupIcmsRule::query()->firstOrCreate(
            ['tax_group_id' => $defaultGroup->id, 'rule_scope' => 'default'],
            [
                'cst' => '00',
                'origin' => '0',
                'rate_percent' => 18.0,
            ]
        );

        $rentalGroup = TaxGroup::query()->firstOrCreate(
            ['name' => 'Locação de equipamentos móveis'],
            ['description' => 'Locação móvel SV 31 — sem ICMS/ISS, PIS/COFINS cumulativo', 'active' => true]
        );

        TaxGroupIcmsRule::query()->firstOrCreate(
            ['tax_group_id' => $rentalGroup->id, 'rule_scope' => 'default'],
            ['cst' => '41', 'origin' => '0', 'rate_percent' => 0]
        );

        TaxGroupPisRule::query()->firstOrCreate(
            ['tax_group_id' => $rentalGroup->id],
            ['cst' => '01', 'calculation_type' => 'percentual', 'rate_percent' => 0.65]
        );

        TaxGroupCofinsRule::query()->firstOrCreate(
            ['tax_group_id' => $rentalGroup->id],
            ['cst' => '01', 'calculation_type' => 'percentual', 'rate_percent' => 3.0]
        );

        TaxGroupIbsCbsRule::query()->firstOrCreate(
            ['tax_group_id' => $rentalGroup->id],
            [
                'cst_code' => '000',
                'class_trib_code' => '000001',
                'tax_classification' => '000',
                'cbs_rate' => 0.9,
                'ibs_state_rate' => 0.1,
                'ibs_municipal_rate' => 0,
            ]
        );

        TaxGroup::query()->firstOrCreate(
            ['name' => 'Simples Nacional'],
            ['description' => 'Template Simples Nacional — CSOSN 400 na remessa', 'active' => true]
        );

        $simplesGroup = TaxGroup::query()->where('name', 'Simples Nacional')->first();
        if ($simplesGroup) {
            TaxGroupIcmsRule::query()->firstOrCreate(
                ['tax_group_id' => $simplesGroup->id, 'rule_scope' => 'default'],
                ['cst' => '400', 'origin' => '0', 'rate_percent' => 0]
            );
        }

        OperationNature::query()->firstOrCreate(
            ['name' => 'Venda de mercadoria'],
            [
                'pattern' => 'sale',
                'direction' => 'outbound',
                'tax_group_id' => $defaultGroup->id,
                'cfop_internal' => '5102',
                'cfop_interstate' => '6102',
                'active' => true,
            ]
        );

        OperationNature::query()->firstOrCreate(
            ['name' => 'Compra para comercialização'],
            [
                'pattern' => 'purchase',
                'direction' => 'inbound',
                'tax_group_id' => $defaultGroup->id,
                'cfop_internal' => '1102',
                'cfop_interstate' => '2102',
                'active' => true,
            ]
        );

        OperationNature::query()->firstOrCreate(
            ['name' => 'Locação de equipamentos'],
            [
                'pattern' => 'rental',
                'direction' => 'outbound',
                'tax_group_id' => $rentalGroup->id,
                'cfop_internal' => '5908',
                'cfop_interstate' => '6908',
                'active' => true,
            ]
        );

        OperationNature::query()->firstOrCreate(
            ['name' => 'Retorno de locação'],
            [
                'pattern' => 'rental_return',
                'direction' => 'inbound',
                'tax_group_id' => $rentalGroup->id,
                'cfop_internal' => '1908',
                'cfop_interstate' => '2908',
                'active' => true,
            ]
        );

        OperationNature::query()->firstOrCreate(
            ['name' => 'Prestação de serviços'],
            [
                'pattern' => 'service',
                'direction' => 'outbound',
                'service_type' => 'in_person',
                'active' => true,
            ]
        );

        ServiceActivity::query()->firstOrCreate(
            ['description' => 'Manutenção e reparo de equipamentos'],
            [
                'service_code' => '14.01',
                'iss_rate' => 5.0,
                'iss_exigibility' => '1',
                'active' => true,
            ]
        );

        ServiceActivity::query()->firstOrCreate(
            ['description' => 'Montagem e instalação'],
            [
                'service_code' => '14.06',
                'iss_rate' => 5.0,
                'iss_exigibility' => '1',
                'active' => true,
            ]
        );
    }
}
