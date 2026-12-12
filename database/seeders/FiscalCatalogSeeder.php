<?php

namespace Database\Seeders;

use App\Models\FiscalCtribNac;
use App\Models\FiscalIn1234WithholdingLine;
use App\Models\FiscalLegalNature;
use App\Services\Fiscal\FiscalCatalogSyncService;
use Illuminate\Database\Seeder;

class FiscalCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(FiscalCatalogSyncService::class)->syncAll();
        $this->seedCtribNac();
        $this->seedIn1234();
        $this->seedLegalNatures();
    }

    private function seedCtribNac(): void
    {
        $items = [
            ['99.04.01', 'Locação de bens móveis', 'bensMoveis'],
            ['99.03.01', 'Locação de imóvel', 'imovel'],
            ['99.01.01', 'Outros sem ISSQN/ICMS', null],
        ];

        foreach ($items as [$code, $desc, $group]) {
            FiscalCtribNac::query()->firstOrCreate(
                ['code' => $code],
                ['description' => $desc, 'group_xml' => $group, 'active' => true]
            );
        }
    }

    private function seedIn1234(): void
    {
        FiscalIn1234WithholdingLine::query()->firstOrCreate(
            ['line_key' => 'rental_movables'],
            [
                'revenue_code' => '6190',
                'description' => 'Administração, locação ou cessão de bens móveis e imóveis',
                'ir_rate' => 4.80,
                'csll_rate' => 1.00,
                'cofins_rate' => 3.00,
                'pis_rate' => 0.65,
                'total_rate' => 9.45,
                'active' => true,
            ]
        );

        FiscalIn1234WithholdingLine::query()->firstOrCreate(
            ['line_key' => 'goods_general'],
            [
                'revenue_code' => '6147',
                'description' => 'Mercadorias e bens em geral',
                'ir_rate' => 1.20,
                'csll_rate' => 1.00,
                'cofins_rate' => 3.00,
                'pis_rate' => 0.65,
                'total_rate' => 5.85,
                'active' => true,
            ]
        );
    }

    private function seedLegalNatures(): void
    {
        $natures = [
            ['1015', 'Órgão Público do Poder Executivo Federal', true, false, 'uniao', 1],
            ['1031', 'Órgão Público do Poder Executivo Estadual', true, false, 'estado', 2],
            ['1244', 'Município', true, false, 'municipio', 4],
            ['2011', 'Empresa Pública', false, true, 'nenhum', null],
            ['2038', 'Sociedade de Economia Mista', false, true, 'nenhum', null],
            ['2062', 'Sociedade Empresária Limitada', false, false, 'nenhum', null],
        ];

        foreach ($natures as [$code, $desc, $publicLaw, $publicCo, $sphere, $tpEnte]) {
            FiscalLegalNature::query()->firstOrCreate(
                ['code' => $code],
                [
                    'description' => $desc,
                    'is_public_law' => $publicLaw,
                    'is_public_company' => $publicCo,
                    'tp_ente_gov' => $tpEnte,
                    'active' => true,
                ]
            );
        }
    }
}
