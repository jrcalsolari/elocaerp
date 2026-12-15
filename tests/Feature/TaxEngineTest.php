<?php

use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\TaxGroup;
use App\Services\Fiscal\FiscalSimulatorService;
use App\Services\Fiscal\TaxEngineService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FiscalCatalogSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    withTenant(fn () => (new FiscalCatalogSeeder)->run());
});

test('motor calcula locação privada 2026 com IBS/CBS 0,9+0,1 sem retenção', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        // PIS/COFINS não cumulativo (1,65% / 7,6%) só existe no Lucro Real.
        $branch = Branch::query()->where('is_main', true)->first();
        $branch?->update(['tax_regime' => 'lucro_real']);

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'branch' => $branch,
            'competence_date' => '2026-08-01',
            'destination_state' => 'SP',
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['legacy']['icms']['amount'])->toBe(0.0);
    expect($result['legacy']['iss']['amount'])->toBe(0.0);
    expect($result['legacy']['pis']['rate'])->toBe(1.65);
    expect($result['legacy']['cofins']['rate'])->toBe(7.6);
    expect($result['reform']['cbs']['rate'])->toBe(0.9);
    expect($result['reform']['ibs_state']['rate'])->toBe(0.1);
    expect($result['withholding_amount'])->toBe(0.0);
    expect($result['fato_gerador'])->toBe('competencia');
});

test('motor aplica IN 1234 9,45% para locação tomador União', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Ministério Teste',
            'is_client' => true,
            'is_public_law' => true,
            'tp_ente_gov' => 1,
            'ind_ie_dest' => 9,
        ]);

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'partner' => $partner,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['withholding_amount'])->toBe(94.5);
    expect($result['net_amount'])->toBe(905.5);
    expect($result['withholdings']['lines'][0]['revenue_code'])->toBe('6190');
    expect($result['fato_gerador'])->toBe('pagamento');
});

test('motor retém só IR 4,8% para tomador Município', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Prefeitura Teste',
            'is_client' => true,
            'is_public_law' => true,
            'tp_ente_gov' => 4,
            'ind_ie_dest' => 9,
        ]);

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'partner' => $partner,
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['withholding_amount'])->toBe(48.0);
    expect($result['withholdings']['lines'][0]['rates']['ir'])->toBe(4.8);
    expect($result['withholdings']['lines'][0]['rates']['csll'])->toBe(0.0);
});

test('motor dispensa IN 1234 para emitente Simples Nacional', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        $branch = Branch::query()->where('is_main', true)->first();
        $branch?->update(['tax_regime' => 'simples_nacional']);

        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Prefeitura Teste',
            'is_public_law' => true,
            'tp_ente_gov' => 4,
        ]);

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'partner' => $partner,
            'branch' => $branch,
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['withholding_amount'])->toBe(0.0);
    expect($result['withholdings']['dispensed'] ?? false)->toBeTrue();
});

test('remessa locação usa CFOP 5908 e CST 41', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $nature = OperationNature::query()->where('pattern', 'rental')->firstOrFail();

        return $engine->calculate([
            'base_amount' => 1000,
            'operation_nature_id' => $nature->id,
            'is_shipment' => true,
            'destination_state' => 'SP',
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['cfop'])->toBe('5908');
    expect($result['legacy']['icms']['cst'])->toBe('41');
    expect($result['legacy']['icms']['amount'])->toBe(0.0);
    expect($result['reform']['class_trib'])->toBe('410999');
    expect($result['reform']['total'])->toBe(0.0);
});

test('RN-FAT-41 contrato misto rateia aluguel e serviço 14.01', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'competence_date' => '2026-08-01',
            'lines' => [
                ['type' => 'rental_movable', 'amount' => 700],
                ['type' => 'service', 'amount' => 300, 'lc116_code' => '14.01', 'pcr_applicable' => true, 'iss_rate' => 5],
            ],
        ]);
    });

    expect($result['c_trib_nac'])->toBe('99.04.01');
    expect($result['legacy']['iss']['amount'])->toBe(15.0);
    expect($result['classified_lines'][1]['c_trib_nac'])->toBe('14.01');
});

test('RN-FAT-23 caução fica fora da base até apropriação', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        return $engine->calculate([
            'base_amount' => 1000,
            'deposit_amount' => 200,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'rental_movable', 'amount' => 1000]],
        ]);
    });

    expect($result['base_amount'])->toBe(1000.0);
    expect($result['deposit_amount'])->toBe(200.0);
    expect($result['gross_amount'])->toBe(1000.0);
});

test('RN-FAT-12 Simples 2026 não soma IBS/CBS no DAS', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        $branch = Branch::query()->where('is_main', true)->first();
        $branch?->update(['tax_regime' => 'simples_nacional', 'crt' => 1]);

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'branch' => $branch,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'rental_movable', 'amount' => 1000]],
        ]);
    });

    expect($result['reform']['skip_das'])->toBeTrue();
    expect($result['tax_amount'])->toBe($result['legacy']['total']);
});

test('RN-FAT-20 locação imóvel usa 99.03.01 e redução 200027', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'rental_realty', 'amount' => 1000]],
        ]);
    });

    expect($result['c_trib_nac'])->toBe('99.03.01');
    expect($result['reform']['class_trib'])->toBe('200027');
    expect($result['reform']['cbs']['rate'])->toBe(0.27);
});

test('RN-FAT-33 PCR 4,65% em serviço 14.01 para PJ privada', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'service', 'amount' => 1000, 'lc116_code' => '14.01', 'pcr_applicable' => true, 'iss_rate' => 5]],
        ]);
    });

    expect($result['withholding_amount'])->toBe(46.5);
    expect($result['withholdings']['lines'][0]['line_key'])->toBe('pcr');
});

test('RN-FAT-45 operador acessório sem cessão de MO não gera PCR', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        return $engine->calculate([
            'base_amount' => 1000,
            'labor_assignment' => false,
            'lines' => [
                ['type' => 'rental_movable', 'amount' => 800],
                ['type' => 'service', 'amount' => 200, 'lc116_code' => '14.06', 'pcr_applicable' => false],
            ],
        ]);
    });

    expect($result['withholding_amount'])->toBe(0.0);
});

test('RN-FAT-32 remessa SN usa CSOSN 400', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $branch = Branch::query()->where('is_main', true)->first();
        $branch?->update(['tax_regime' => 'simples_nacional', 'crt' => 1]);

        return $engine->calculate([
            'base_amount' => 1000,
            'branch' => $branch,
            'is_shipment' => true,
            'destination_state' => 'SP',
            'lines' => [['type' => 'rental_movable', 'amount' => 1000]],
        ]);
    });

    expect($result['legacy']['icms']['cst'])->toBe('400');
    expect($result['cfop'])->toBe('5908');
});

test('ICMS de mercadoria calcula FCP e ST isolados da locação', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        $group->icmsRules()->updateOrCreate(
            ['state_code' => 'RJ', 'rule_scope' => 'default'],
            ['cst' => '00', 'rate_percent' => 18, 'fcp_rate' => 2, 'st_mva_percent' => 40, 'st_rate' => 18]
        );

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'destination_state' => 'RJ',
            'lines' => [['type' => 'goods', 'amount' => 1000, 'ncm' => '84818090', 'cest' => '0100100']],
        ]);
    });

    expect($result['legacy']['icms']['amount'])->toBeGreaterThan(0);
    expect($result['legacy']['icms']['goods']['fcp']['amount'])->toBeGreaterThan(0);
    expect($result['legacy']['icms']['goods']['st']['amount'])->toBeGreaterThan(0);
    expect($result['cfop'])->toBe('6102');

    $goods = $result['legacy']['icms']['goods'];
    $base = round(
        1000
        - $result['legacy']['pis']['amount']
        - $result['legacy']['cofins']['amount']
        - $result['legacy']['icms']['amount']
        - $goods['fcp']['amount']
        - $goods['difal']['vICMSUFDest']
        - $goods['difal']['vFCPUFDest']
        - ($result['legacy']['iss']['amount'] ?? 0),
        2,
    );
    expect($result['reform']['v_bc'])->toBe($base)
        ->and($result['reform']['cbs']['base'])->toBe($base);
});

test('simulador aplica cenário oficial da União com retenção 9,45%', function () {
    $result = withTenant(fn () => app(FiscalSimulatorService::class)->simulate([
        'base_amount' => 1000,
        'scenario' => 'uniao',
        'competence_date' => '2026-08-01',
    ]));

    expect($result['withholding_amount'])->toBe(94.5);
    expect($result['fato_gerador'])->toBe('pagamento');
});

test('RN-FAT-14 desconto incondicional sai da BC', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        return $engine->calculate([
            'base_amount' => 1000,
            'unconditional_discount' => 100,
            'conditional_discount' => 50,
            'lines' => [['type' => 'rental_movable', 'amount' => 1000]],
        ]);
    });

    expect($result['base_amount'])->toBe(900.0);
    expect($result['unconditional_discount'])->toBe(100.0);
});

test('NFS-e locação móvel preenche tribMun com não incidência ISS', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'rental_movable', 'amount' => 1000, 'c_trib_nac' => '99.04.01']],
        ]);
    });

    expect($result['nfse']['tribMun']['tribISSQN'])->toBe('4');
    expect($result['nfse']['tribMun']['exigISSQN'])->toBe('2');
    expect($result['nfse']['tribMun']['tpRetISSQN'])->toBe('1');
    expect($result['nfse']['tribMun']['vISSQN'])->toBe(0.0);
    expect($result['nfse']['tribMun']['cTribNac'])->toBe('99.04.01');
    expect($result['nfse']['totTrib']['pTotTribFed'])->toBeGreaterThan(0);
});

test('serviço 14.01 com retenção ISS usa tpRetISSQN 2', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Tomador retém ISS',
            'is_client' => true,
            'withholds_iss' => true,
        ]);

        return $engine->calculate([
            'base_amount' => 1000,
            'partner' => $partner,
            'competence_date' => '2026-08-01',
            'lines' => [[
                'type' => 'service',
                'amount' => 1000,
                'lc116_code' => '14.01',
                'c_trib_nac' => '14.01',
                'iss_rate' => 5,
                'iss_exigibility' => '1',
                'withhold_iss' => true,
                'pcr_applicable' => false,
            ]],
        ]);
    });

    expect($result['nfse']['tribMun']['tpRetISSQN'])->toBe('2');
    expect($result['nfse']['tribMun']['vISSQN'])->toBe(50.0);
    expect($result['withholding_amount'])->toBe(50.0);
});
