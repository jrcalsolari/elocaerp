<?php

use App\Enums\ControlMode;
use App\Enums\FiscalDocumentType;
use App\Enums\LineType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalIndOp;
use App\Models\FiscalInterstateRate;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Models\TaxGroupIcmsRule;
use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Services\Fiscal\FiscalDocumentBuilderService;
use App\Services\Fiscal\FiscalParametrizationGate;
use App\Services\Fiscal\IcmsGoodsCalculator;
use App\Services\Fiscal\Lc227InstituteOrder;
use App\Services\Fiscal\ReformXmlBuilder;
use App\Services\Fiscal\TaxEngineService;
use App\Services\Fiscal\UbTotalsValidator;
use App\Support\Fiscal\FiscalRounding;
use App\Support\Fiscal\TpRetPisCofinsResolver;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FiscalCatalogSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    withTenant(fn () => (new FiscalCatalogSeeder)->run());
    app(FiscalCatalogSyncService::class)->syncInterstateRates();
    app(FiscalCatalogSyncService::class)->syncIndOp();
});

test('TpRetPisCofins resolve retenção consolidada tipo 2', function () {
    expect(TpRetPisCofinsResolver::resolve(0, 0, 0))->toBe('0');
    expect(TpRetPisCofinsResolver::resolve(10, 0, 0))->toBe('5');
    expect(TpRetPisCofinsResolver::resolve(10, 5, 0))->toBe('4');
    expect(TpRetPisCofinsResolver::consolidatedRetAmount(10, 5, 3))->toBe(18.0);
});

test('DPS XML multi-linha gera blocos serv distintos', function () {
    $engine = app(TaxEngineService::class);
    $xmlBuilder = app(ReformXmlBuilder::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1500,
        'competence_date' => '2026-08-01',
        'lines' => [
            ['type' => 'rental', 'amount' => 1000],
            ['type' => 'service', 'amount' => 500, 'lc116_code' => '14.01', 'c_trib_nac' => '14.01', 'iss_rate' => 5, 'pcr_applicable' => false],
        ],
    ]));

    $doc = FiscalDocument::query()->make(['gross_amount' => 1500]);
    $payload = $xmlBuilder->buildDpsPayload($doc, $result);
    $xml = $payload['dps_xml'];

    expect(substr_count($xml, '<serv>'))->toBeGreaterThanOrEqual(2);
});

test('gate wizard exige service_activity_id com serviço acessório', function () {
    $gate = app(FiscalParametrizationGate::class);

    withTenant(function () use ($gate) {
        $branch = Branch::query()->first();
        $branch?->update(['crt' => 3, 'tax_regime' => 'lucro_presumido', 'ibge_code' => '3550308', 'address' => ['state' => 'SP']]);

        $doc = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'draft',
            'subtotal' => 1000,
            'total' => 1000,
            'metadata' => ['additional_service_amount' => 200],
        ]);

        $errors = $gate->missing($branch, null, $doc, 2026);
        expect($errors)->toHaveKey('document.service_activity_id');
    });
});

test('PIS mode cumulative na filial aplica 0,65 e 3%', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $branch = Branch::query()->first();
        $branch?->update(['rental_pis_mode' => 'cumulative']);

        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'branch' => $branch,
            'lines' => [['type' => 'rental', 'amount' => 1000, 'own_asset' => true]],
        ]);
    });

    expect($result['legacy']['pis']['rate'])->toBe(0.65);
    expect($result['legacy']['cofins']['rate'])->toBe(3.0);
    expect($result['legacy']['pis']['cumulative'])->toBeTrue();
});

test('PIS mode non_cumulative na filial aplica alíquotas LR', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $branch = Branch::query()->first();
        $branch?->update(['rental_pis_mode' => 'non_cumulative', 'tax_regime' => 'lucro_real']);

        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'branch' => $branch,
            'lines' => [['type' => 'rental', 'amount' => 1000, 'own_asset' => true]],
        ]);
    });

    expect($result['legacy']['pis']['rate'])->toBe(1.65);
    expect($result['legacy']['cofins']['rate'])->toBe(7.6);
});

test('locação no lucro presumido fica no PIS e COFINS cumulativos mesmo com a filial marcada como não cumulativa', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $branch = Branch::query()->first();
        $branch?->update(['rental_pis_mode' => 'non_cumulative', 'tax_regime' => 'lucro_presumido']);

        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'branch' => $branch,
            'lines' => [['type' => 'rental', 'amount' => 1000, 'own_asset' => true]],
        ]);
    });

    expect($result['legacy']['pis']['rate'])->toBe(0.65)
        ->and($result['legacy']['cofins']['rate'])->toBe(3.0)
        ->and($result['legacy']['pis']['cumulative'])->toBeTrue();
});

test('usage_location_ibge diferente gera ind_dest 1', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $branch = Branch::query()->first();
        $branch?->update(['ibge_code' => '3550308']);

        return $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'branch' => $branch,
            'usage_location_ibge' => '3304557',
            'lines' => [['type' => 'rental', 'amount' => 1000]],
        ]);
    });

    expect($result['ind_dest'])->toBe(1);
});

test('ST deduz ICMS próprio do valor ST', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $result = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'SP', 'rule_scope' => 'state'],
            ['cst' => '10', 'rate_percent' => 18, 'st_mva_percent' => 40, 'st_rate' => 18],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'SP', 'SP');
    });

    expect($result['st']['amount'])->toBeGreaterThan(0);
    expect($result['st']['base'])->toBeGreaterThan(1000);
});

test('venda de mercadoria sem NCM, origem, alíquota ou endereço não emite', function () {
    $gate = app(FiscalParametrizationGate::class);

    $errors = withTenant(function () use ($gate) {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'tax_regime' => 'lucro_presumido',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => ['state' => 'SP', 'street' => 'Rua da Filial', 'city' => 'Sao Paulo', 'zip_code' => '01001000'],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente sem endereco',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $product = Product::query()->create([
            'name' => 'Cimento sem fiscal',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'is_service' => false,
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'sale',
            'status' => 'draft',
            'subtotal' => 50,
            'total' => 50,
        ]);
        $doc->items()->create([
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 1,
            'unit_price' => 50,
            'total' => 50,
        ]);

        TaxGroup::query()->update(['is_default' => false]);

        return $gate->missing($branch->fresh(), $partner->fresh(), $doc->fresh(['items.product']), 2025);
    });

    expect($errors)->toHaveKey('partner.address')
        ->and($errors)->toHaveKey('tax_group')
        ->and(collect($errors)->keys()->contains(fn ($key) => str_ends_with((string) $key, '.ncm')))->toBeTrue()
        ->and(collect($errors)->keys()->contains(fn ($key) => str_ends_with((string) $key, '.origin')))->toBeTrue();
});

test('venda interna com alíquota de ICMS cadastrada passa no gate', function () {
    $gate = app(FiscalParametrizationGate::class);

    [$blocked, $ready] = withTenant(function () use ($gate) {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'tax_regime' => 'lucro_presumido',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => ['state' => 'SP', 'street' => 'Rua da Filial', 'city' => 'Sao Paulo', 'zip_code' => '01001000'],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente com endereco',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $partner->addresses()->create([
            'type' => 'main',
            'street' => 'Rua do Cliente',
            'number' => '50',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
            'is_primary' => true,
        ]);
        $ncm = Ncm::query()->create(['code' => '25232910', 'description' => 'Cimento']);
        $group = TaxGroup::query()->create(['name' => 'Venda SP teste', 'active' => true]);
        $rule = TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => 'SP',
            'rule_scope' => 'state',
            'cst' => '00',
            'rate_percent' => 0,
        ]);
        $product = Product::query()->create([
            'name' => 'Cimento parametrizado',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'is_service' => false,
            'ncm_id' => $ncm->id,
            'origin' => '0',
            'default_tax_group_id' => $group->id,
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'sale',
            'status' => 'draft',
            'subtotal' => 50,
            'total' => 50,
        ]);
        $doc->items()->create([
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 1,
            'unit_price' => 50,
            'total' => 50,
        ]);

        $blocked = $gate->missing($branch->fresh(), $partner->fresh(), $doc->fresh(), 2025);
        $rule->update(['rate_percent' => 18]);
        $ready = $gate->missing($branch->fresh(), $partner->fresh(), $doc->fresh(), 2025);

        return [$blocked, $ready];
    });

    expect($blocked)->toHaveKey('tax_group.icms.SP')
        ->and($ready)->not->toHaveKey('tax_group.icms.SP')
        ->and($ready)->not->toHaveKey('partner.address')
        ->and($ready)->not->toHaveKey('tax_group');
});

test('alíquota padrão do grupo vale quando a regra da UF está em branco', function () {
    $gate = app(FiscalParametrizationGate::class);
    $calculator = app(IcmsGoodsCalculator::class);

    [$errors, $icms] = withTenant(function () use ($gate, $calculator) {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'tax_regime' => 'lucro_presumido',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => ['state' => 'SP', 'street' => 'Rua da Filial', 'city' => 'Sao Paulo', 'zip_code' => '01001000'],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente cadeia ICMS',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $partner->addresses()->create([
            'type' => 'main',
            'street' => 'Rua do Cliente',
            'number' => '50',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
            'is_primary' => true,
        ]);
        $ncm = Ncm::query()->create(['code' => '25232910', 'description' => 'Cimento']);
        $group = TaxGroup::query()->create(['name' => 'Padrao com UF vazia', 'active' => true]);
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => null,
            'rule_scope' => 'default',
            'cst' => '00',
            'rate_percent' => 18,
        ]);
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => 'SP',
            'rule_scope' => 'state',
            'cst' => null,
            'rate_percent' => null,
        ]);
        $product = Product::query()->create([
            'name' => 'Cimento com grupo',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'is_service' => false,
            'ncm_id' => $ncm->id,
            'origin' => '0',
            'default_tax_group_id' => $group->id,
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'sale',
            'status' => 'draft',
            'subtotal' => 50.30,
            'total' => 50.30,
        ]);
        $doc->items()->create([
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 1,
            'unit_price' => 50.30,
            'total' => 50.30,
        ]);

        $errors = $gate->missing($branch->fresh(), $partner->fresh(), $doc->fresh(), 2026);
        $icms = $calculator->calculate(50.30, $group->fresh(['icmsRules']), 'SP', 'SP');

        return [$errors, $icms];
    });

    expect($errors)->not->toHaveKey('tax_group.icms.SP');
    expect($icms['rate'])->toBe(18.0);
    expect($icms['cst'])->toBe('00');
    expect($icms['amount'])->toBe(9.05);
});

test('alíquota da UF prevalece sobre a padrão do grupo', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $icms = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->create(['name' => 'Padrao e UF', 'active' => true]);
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => null,
            'rule_scope' => 'default',
            'cst' => '00',
            'rate_percent' => 18,
            'fcp_rate' => 0,
        ]);
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => 'RJ',
            'rule_scope' => 'state',
            'cst' => '00',
            'rate_percent' => 12,
            'fcp_rate' => 2,
        ]);

        return $calculator->calculate(100, $group->fresh(['icmsRules']), 'RJ', 'SP');
    });

    expect($icms['rate'])->toBe(12.0);
    expect($icms['fcp']['rate'])->toBe(2.0);
    expect($icms['amount'])->toBe(12.0);
});

test('CST de benefício sem código fiscal do produto é bloqueado', function () {
    $gate = app(FiscalParametrizationGate::class);

    $errors = withTenant(function () use ($gate) {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'tax_regime' => 'lucro_presumido',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => ['state' => 'SP', 'street' => 'Rua da Filial', 'city' => 'Sao Paulo', 'zip_code' => '01001000'],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente beneficio',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $partner->addresses()->create([
            'type' => 'main',
            'street' => 'Rua do Cliente',
            'number' => '50',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
            'is_primary' => true,
        ]);
        $ncm = Ncm::query()->create(['code' => '25232910', 'description' => 'Cimento']);
        $group = TaxGroup::query()->create(['name' => 'Isencao sem beneficio', 'active' => true]);
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $group->id,
            'state_code' => 'SP',
            'rule_scope' => 'state',
            'cst' => '40',
            'rate_percent' => 0,
        ]);
        $product = Product::query()->create([
            'name' => 'Produto isento',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'ncm_id' => $ncm->id,
            'origin' => '0',
            'default_tax_group_id' => $group->id,
            'tax_benefit_code' => 'SEM CBENEF',
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'sale',
            'status' => 'draft',
            'subtotal' => 50,
            'total' => 50,
        ]);
        $doc->items()->create([
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 1,
            'unit_price' => 50,
            'total' => 50,
        ]);

        return $gate->missing($branch->fresh(), $partner->fresh(), $doc->fresh(), 2025);
    });

    expect(collect($errors)->keys()->contains(fn ($key) => str_ends_with((string) $key, '.c_benef')))->toBeTrue();
});

test('gate empenho exige commitment ou processo para público', function () {
    $gate = app(FiscalParametrizationGate::class);

    withTenant(function () use ($gate) {
        $branch = Branch::query()->first();
        $branch?->update(['crt' => 3, 'tax_regime' => 'lucro_presumido', 'ibge_code' => '3550308', 'address' => ['state' => 'SP']]);
        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Prefeitura Teste',
            'is_client' => true,
            'is_public_law' => true,
            'tp_ente_gov' => 4,
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'draft',
            'subtotal' => 1000,
            'total' => 1000,
        ]);

        $errors = $gate->missing($branch, $partner, $doc, 2026);
        expect($errors)->toHaveKey('document.commitment_number');
    });
});

test('gate empenho libera quando commitment preenchido', function () {
    $gate = app(FiscalParametrizationGate::class);

    withTenant(function () use ($gate) {
        $branch = Branch::query()->first();
        $branch?->update(['crt' => 3, 'tax_regime' => 'lucro_presumido', 'ibge_code' => '3550308', 'address' => ['state' => 'SP']]);
        $partner = Partner::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'pj',
            'name' => 'Prefeitura Com Empenho',
            'is_client' => true,
            'is_public_law' => true,
            'tp_ente_gov' => 4,
        ]);
        $doc = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'draft',
            'subtotal' => 1000,
            'total' => 1000,
            'commitment_number' => '2026NE001234',
        ]);

        $errors = $gate->missing($branch, $partner, $doc, 2026);
        expect($errors)->not->toHaveKey('document.commitment_number');
    });
});

test('cIndOp resolve do catálogo para remessa', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'is_shipment' => true,
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['reform']['c_ind_op'])->toBe(
        (int) (FiscalIndOp::query()->where('operation_pattern', 'shipment')->value('code') ?? 2)
    );
});

test('half-even arredonda 2,005 para 2,00', function () {
    expect(FiscalRounding::money(2.005))->toBe(2.0);
    expect(FiscalRounding::money(2.015))->toBe(2.02);
});

test('interstate rate usa catálogo central antes do default', function () {
    FiscalInterstateRate::query()->updateOrCreate(
        ['origin_state' => 'SP', 'dest_state' => 'RJ'],
        ['rate_percent' => 7, 'active' => true],
    );

    $calculator = app(IcmsGoodsCalculator::class);
    $result = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'RJ', 'SP', true, 9);
    });

    expect($result['difal']['interstate_rate'])->toBe(7.0);
});

test('CST 51 aplica deferral_percent sobre ICMS', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $result = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'SP', 'rule_scope' => 'state'],
            ['cst' => '51', 'rate_percent' => 18, 'deferral_percent' => 50],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'SP', 'SP');
    });

    expect($result['cst'])->toBe('51');
    expect($result['amount'])->toBeLessThan(180);
});

test('NFS-e exclui ICMS da BC reforma', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['dfe_type'])->toBe('nfse');
    expect($result['reform']['cbs']['base'])->toBeLessThan(1000);
});

test('locação móvel recebe NBS padrão 120010300', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['classified_lines'][0]['nbs_code'])->toBe('120010300');
});

test('indexation_percent aumenta BC classificada', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(function () use ($engine) {
        $doc = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'draft',
            'subtotal' => 1000,
            'total' => 1000,
            'metadata' => ['indexation_percent' => 10],
        ]);
        $doc->items()->create([
            'quantity' => 1,
            'unit_price' => 1000,
            'total' => 1000,
            'sort_order' => 0,
        ]);

        return $engine->calculate([
            'base_amount' => 1100,
            'competence_date' => '2026-08-01',
            'commercial_document' => $doc,
        ]);
    });

    expect($result['base_amount'])->toBe(1210.0);
});

test('caução não apropriada fica fora da BC', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [
            ['type' => 'rental', 'amount' => 1000],
            ['type' => 'deposit', 'amount' => 500, 'appropriated' => false],
        ],
    ]));

    expect($result['base_amount'])->toBe(1000.0);
    expect($result['deposit_amount'])->toBe(500.0);
});

test('operation_type comodato ativa remessa', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'operation_type' => 'comodato',
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['reform']['cbs']['amount'])->toBe(0.0);
    expect($result['cfop'])->toBe('5908');
});

test('Lc227 aplica ordem quando múltiplos institutos', function () {
    $service = app(Lc227InstituteOrder::class);
    $result = $service->apply([
        'g_red' => ['pRedIBS' => 20, 'pRedCBS' => 10],
        'gov_reducer_percent' => 0,
    ], 1.0);

    expect($result['applied'])->toContain('g_red');
    expect($result['factor'])->toBeLessThan(1.0);
});

test('UbTotalsValidator aceita totais coerentes', function () {
    $validator = app(UbTotalsValidator::class);
    $engine = app(TaxEngineService::class);

    $taxResult = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($validator->violations($taxResult))->toBe([]);
});

test('NF-e UB XML inclui blocos FCP ST e gCompraGov quando aplicável', function () {
    $engine = app(TaxEngineService::class);
    $xmlBuilder = app(ReformXmlBuilder::class);

    $result = withTenant(function () use ($engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'SP', 'rule_scope' => 'state'],
            ['cst' => '10', 'rate_percent' => 18, 'fcp_rate' => 2, 'st_mva_percent' => 30, 'st_rate' => 18],
        );

        return $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'competence_date' => '2026-08-01',
            'lines' => [['type' => 'goods', 'amount' => 1000, 'ncm' => '84291100']],
        ]);
    });

    $doc = FiscalDocument::query()->make(['gross_amount' => 1000]);
    $xml = $xmlBuilder->buildNfeUbXml($doc, $result);

    expect($xml)->toContain('<FCP>');
    expect($xml)->toContain('<ICMSST>');
});

test('INSS cessão MO reflete no legacy', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'labor_assignment' => true,
        'lines' => [['type' => 'service', 'amount' => 1000, 'lc116_code' => '14.06', 'labor_assignment' => true, 'pcr_applicable' => false]],
    ]));

    expect($result['legacy']['inss']['amount'])->toBe(110.0);
});

test('used_asset flag aparece em classified_lines de mercadoria', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [['type' => 'goods', 'amount' => 1000, 'used_asset' => true]],
    ]));

    expect($result['classified_lines'][0]['used_asset'])->toBeTrue();
});

test('FiscalDocumentBuilder persiste impostos FCP ST DIFAL', function () {
    $builder = app(FiscalDocumentBuilderService::class);
    $engine = app(TaxEngineService::class);

    withTenant(function () use ($builder, $engine) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20],
        );

        $taxResult = $engine->calculate([
            'base_amount' => 1000,
            'tax_group_id' => $group->id,
            'competence_date' => '2026-08-01',
            'destination_state' => 'RJ',
            'ind_final' => true,
            'ind_ie_dest' => 9,
            'lines' => [['type' => 'goods', 'amount' => 1000, 'ncm' => '84291100']],
        ]);

        $billing = FiscalDocument::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => FiscalDocumentType::RentalInvoice,
            'status' => 'issued',
            'gross_amount' => 1000,
            'subtotal' => 1000,
            'total' => 1000,
            'net_amount' => 1000,
            'tax_snapshot' => $taxResult,
            'competence_date' => '2026-08-01',
        ]);

        $doc = $builder->buildNfseFromBillingDocument($billing, $taxResult);
        $codes = $doc->items->flatMap->taxes->pluck('tax_code')->all();

        expect($codes)->toContain('DIFAL');
    });
});

test('difal_bc_mode dupla altera base DIFAL', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $unica = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20, 'difal_bc_mode' => 'unica'],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'RJ', 'SP', true, 9);
    });

    $dupla = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20, 'difal_bc_mode' => 'dupla'],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'RJ', 'SP', true, 9);
    });

    expect($dupla['difal']['base'])->not->toBe($unica['difal']['base']);
});

test('tribFedLines expõe linhas separadas em contrato misto', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1500,
        'competence_date' => '2026-08-01',
        'lines' => [
            ['type' => 'rental', 'amount' => 1000],
            ['type' => 'service', 'amount' => 500, 'lc116_code' => '14.01', 'c_trib_nac' => '14.01', 'iss_rate' => 5, 'pcr_applicable' => false],
        ],
    ]));

    expect($result['nfse']['tribFedLines'])->toHaveCount(2);
});

test('LineType rental alias normaliza corretamente', function () {
    expect(LineType::fromAlias('rental'))->toBe(LineType::RentalMovable);
    expect(LineType::fromAlias('goods'))->toBe(LineType::Goods);
});

test('reforma rateio proporcional gera line_amounts', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1500,
        'competence_date' => '2026-08-01',
        'lines' => [
            ['type' => 'rental', 'amount' => 1000],
            ['type' => 'service', 'amount' => 500, 'lc116_code' => '14.01', 'c_trib_nac' => '14.01', 'iss_rate' => 5, 'pcr_applicable' => false],
        ],
    ]));

    expect($result['reform']['line_amounts'])->toHaveCount(2);
    expect(array_sum($result['reform']['line_amounts']))->toBeGreaterThan(0);
});

test('NFC-e de consumidor sem documento não exige CPF do tomador', function () {
    $gate = app(FiscalParametrizationGate::class);

    [$nfce, $nfe] = withTenant(function () use ($gate) {
        $partner = Partner::query()->create([
            'type' => 'pf',
            'name' => 'AO CONSUMIDOR',
            'is_client' => true,
            'ind_final' => true,
        ]);

        return [
            $gate->missing(null, $partner, null, 2026, FiscalDocumentType::Nfce),
            $gate->missing(null, $partner, null, 2026, FiscalDocumentType::Nfe),
        ];
    });

    expect($nfce)->not->toHaveKey('partner.document')
        ->and($nfe)->toHaveKey('partner.document');
});
