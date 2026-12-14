<?php

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\TaxGroup;
use App\Models\TaxGroupIcmsRule;
use App\Services\Fiscal\FiscalDocumentBuilderService;
use App\Services\Fiscal\IcmsGoodsCalculator;
use App\Services\Fiscal\ReformXmlBuilder;
use App\Services\Fiscal\TaxEngineService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FiscalCatalogSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    withTenant(fn () => (new FiscalCatalogSeeder)->run());
});

test('DIFAL interestadual B2C calcula vICMSUFDest', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $result = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'RJ', 'SP', true, 9);
    });

    expect($result['difal']['applicable'])->toBeTrue();
    expect($result['difal']['interstate_rate'])->toBe(12.0);
    expect($result['difal']['vICMSUFDest'])->toBe(100.0);
});

test('interstate rate usa catálogo central ou heurística 7/12', function () {
    $calculator = app(IcmsGoodsCalculator::class);

    $result = withTenant(function () use ($calculator) {
        $group = TaxGroup::query()->where('name', 'Locação de equipamentos móveis')->firstOrFail();
        TaxGroupIcmsRule::query()->updateOrCreate(
            ['tax_group_id' => $group->id, 'state_code' => 'RJ', 'rule_scope' => 'state'],
            ['cst' => '00', 'rate_percent' => 20],
        );

        return $calculator->calculate(1000, $group->fresh(['icmsRules']), 'RJ', 'SP', true, 1);
    });

    expect($result['difal']['interstate_rate'])->toBe(12.0);
});

test('RN-FAT-21 BC do PIS/COFINS na NFS-e é o serviço menos desconto e os valores batem com o motor', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [[
            'type' => 'service',
            'amount' => 1000,
            'lc116_code' => '14.01',
            'c_trib_nac' => '14.01',
            'iss_rate' => 5,
            'iss_exigibility' => '1',
            'pcr_applicable' => false,
        ]],
    ]));

    expect($result['nfse']['tribFed']['vBCPisCofins'])->toBe(1000.0)
        ->and($result['nfse']['tribFed']['vPis'])->toBe((float) $result['legacy']['pis']['amount'])
        ->and($result['nfse']['tribFed']['vCofins'])->toBe((float) $result['legacy']['cofins']['amount']);
});

test('contrato misto expõe tribMunLines distintas', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1500,
        'competence_date' => '2026-08-01',
        'lines' => [
            ['type' => 'rental', 'amount' => 1000],
            ['type' => 'service', 'amount' => 500, 'lc116_code' => '14.01', 'c_trib_nac' => '14.01', 'iss_rate' => 5, 'pcr_applicable' => false],
        ],
    ]));

    expect($result['nfse']['tribMunLines'])->toHaveCount(2);
    expect($result['nfse']['tribMunLines'][0]['tribISSQN'])->toBe('4');
    expect($result['nfse']['tribMunLines'][1]['tribISSQN'])->toBe('1');
});

test('retorno usa CFOP 1908 interno', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'destination_state' => 'SP',
        'is_return' => true,
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['cfop'])->toBe('1908');
});

test('transferência mesma PJ usa 410002', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'is_shipment' => true,
        'is_same_company_transfer' => true,
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['reform']['class_trib'])->toBe('410002');
});

test('serviço exigISSQN 2 mapeia tribISSQN 4', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [[
            'type' => 'service',
            'amount' => 1000,
            'lc116_code' => '14.01',
            'c_trib_nac' => '14.01',
            'iss_exigibility' => '2',
            'pcr_applicable' => false,
        ]],
    ]));

    expect($result['nfse']['tribMun']['tribISSQN'])->toBe('4');
    expect($result['nfse']['tribMun']['exigISSQN'])->toBe('2');
});

test('totTrib inclui vTotTrib calculado', function () {
    $engine = app(TaxEngineService::class);

    $result = withTenant(fn () => $engine->calculate([
        'base_amount' => 1000,
        'competence_date' => '2026-08-01',
        'lines' => [['type' => 'rental', 'amount' => 1000]],
    ]));

    expect($result['nfse']['totTrib']['vTotTrib'])->toBeGreaterThan(0);
});

test('FiscalDocumentBuilder persiste gLocBensMoveis em bens_moveis', function () {
    $builder = app(FiscalDocumentBuilderService::class);
    $xmlBuilder = app(ReformXmlBuilder::class);
    $engine = app(TaxEngineService::class);

    withTenant(function () use ($builder, $xmlBuilder, $engine) {
        $branch = Branch::query()->first();
        $branch?->update(['address' => ['state' => 'SP'], 'ibge_code' => '3550308', 'crt' => 3, 'tax_regime' => 'lucro_presumido']);

        $taxResult = $engine->calculate([
            'base_amount' => 1000,
            'competence_date' => '2026-08-01',
            'branch' => $branch,
            'lines' => [['type' => 'rental', 'amount' => 1000, 'ncm' => '84291100']],
        ]);

        $billingDocument = FiscalDocument::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => FiscalDocumentType::RentalInvoice,
            'number' => 'TEST-001',
            'commercial_document_id' => CommercialDocument::query()->value('id'),
            'gross_amount' => 1000,
            'net_amount' => 1000,
            'subtotal' => 1000,
            'total' => 1000,
            'tax_total' => $taxResult['tax_amount'],
            'withholding_amount' => 0,
            'tax_snapshot' => $taxResult,
            'branch_id' => $branch?->id,
            'competence_date' => '2026-08-01',
            'due_date' => '2026-08-15',
            'status' => 'issued',
        ]);

        $dps = $xmlBuilder->buildDpsPayload($billingDocument, $taxResult);
        expect($dps['gLocBensMoveis'])->not->toBeNull();

        if ($billingDocument->commercial_document_id) {
            $doc = $builder->buildNfseFromBillingDocument($billingDocument, $taxResult);
            expect($doc->items->first()?->bens_moveis)->not->toBeNull();
        }
    });
});
