<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentTax;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Fiscal\PurchaseXmlImportService;
use App\Services\Operation\PurchaseFromXmlImportService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function gedoreXml(): string
{
    return file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
}

test('PurchaseXmlImportService parse extrai dados completos do XML Gedore', function () {
    $service = app(PurchaseXmlImportService::class);
    $parsed = $service->parse(gedoreXml());

    expect($parsed['access_key'])->toBe('43250396736350001242550000001734511486716475')
        ->and($parsed['nfe_number'])->toBe('173451')
        ->and($parsed['items'])->toHaveCount(3)
        ->and($parsed['total'])->toBe(1954.33)
        ->and($parsed['subtotal'])->toBe(1448.30)
        ->and($parsed['icms_tot']['vST'])->toBe(430.71)
        ->and($parsed['icms_tot']['vIPI'])->toBe(75.32)
        ->and($parsed['installments'])->toHaveCount(3)
        ->and($parsed['installments'][0]['amount'])->toBe(938.53);
});

test('FiscalXmlTaxExtractor captura ICMS ST IPI PIS COFINS por item', function () {
    $parsed = app(PurchaseXmlImportService::class)->parse(gedoreXml());
    $item = $parsed['items'][0];
    $codes = collect($item['taxes'])->pluck('tax_code')->all();

    expect($codes)->toContain('ICMS', 'ST', 'FCP', 'FCP_ST', 'ICMS_DESON', 'IPI', 'PIS', 'COFINS');

    $st = collect($item['taxes'])->firstWhere('tax_code', 'ST');
    expect($st['amount'])->toBe(103.94)
        ->and($st['groups']['p_mvast'] ?? null)->toBe(76.78)
        ->and($st['groups']['mod_bcst'] ?? null)->toBe('4');

    $icms = collect($item['taxes'])->firstWhere('tax_code', 'ICMS');
    expect($icms['base_amount'])->toBe(352.66)
        ->and($icms['rate'])->toBe(4.0);
});

test('FiscalXmlTaxExtractor extrai todos os campos ICMSTot do XML', function () {
    $parsed = app(PurchaseXmlImportService::class)->parse(gedoreXml());
    $tot = $parsed['icms_tot'];

    expect($tot)->toHaveKeys([
        'vBC', 'vICMS', 'vICMSDeson', 'vFCP', 'vBCST', 'vST', 'vFCPST', 'vFCPSTRet',
        'vProd', 'vFrete', 'vSeg', 'vDesc', 'vII', 'vIPI', 'vIPIDevol', 'vPIS',
        'vCOFINS', 'vOutro', 'vNF',
    ])
        ->and($tot['vFCP'])->toBe(0.0)
        ->and($tot['vICMSDeson'])->toBe(0.0)
        ->and($tot['vNF'])->toBe(1954.33);
});

test('import xml cria compra em aberto fiscal vinculado e impostos persistidos', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    expect($purchase->type)->toBe(CommercialDocumentType::PurchaseOrder)
        ->and($purchase->status)->toBe('draft')
        ->and((float) $purchase->total)->toBe(1954.33)
        ->and($purchase->items)->toHaveCount(3);

    withTenant(function () use ($purchase) {
        $fiscal = FiscalDocument::query()
            ->where('commercial_document_id', $purchase->id)
            ->first();

        expect($fiscal)->not->toBeNull()
            ->and($fiscal->access_key)->toBe('43250396736350001242550000001734511486716475')
            ->and($fiscal->items)->toHaveCount(3)
            ->and($fiscal->tax_snapshot['icms_tot']['vNF'] ?? null)->toBe(1954.33);

        $taxCodes = FiscalDocumentTax::query()
            ->whereIn('fiscal_document_item_id', $fiscal->items->pluck('id'))
            ->pluck('tax_code')
            ->unique()
            ->all();

        expect($taxCodes)->toContain('ST', 'IPI', 'PIS', 'COFINS', 'ICMS', 'FCP', 'FCP_ST', 'ICMS_DESON');

        $firstItemTaxes = $fiscal->items->first()->taxes;
        $stTax = $firstItemTaxes->firstWhere('tax_code', 'ST');
        expect($stTax)->not->toBeNull()
            ->and((float) $stTax->amount)->toBe(103.94)
            ->and($stTax->groups['p_mvast'] ?? null)->toBe(76.78);

        expect(
            StockMovement::query()->where('reference_type', CommercialDocument::class)->where('reference_id', $purchase->id)->count()
        )->toBe(0);

        expect(
            FinancialTitle::query()->where('commercial_document_id', $purchase->id)->count()
        )->toBe(0);

        expect($purchase->metadata['nfe_access_key'] ?? null)->toBe('43250396736350001242550000001734511486716475');
        expect($purchase->metadata['payments'] ?? [])->toHaveCount(3);
        expect($purchase->metadata['tax_amount'] ?? null)->toBe(506.03);
        expect($purchase->metadata['include_taxes_in_total'] ?? false)->toBeTrue();
    });
});

test('import xml bloqueia chave duplicada em compra em aberto', function () {
    actingAsTenantUser();

    withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    expect(fn () => withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml())))
        ->toThrow(InvalidArgumentException::class, 'Esta NF-e já foi importada');
});

test('import xml permite reimportar após cancelar compra confirmada', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    $this->post(route('operation.purchases.transition', $purchase->id), [
        'status' => 'approved',
    ])->assertRedirect();

    $this->post(route('commercial.documents.cancel', $purchase->id), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(fn () => expect($purchase->fresh()->status)->toBe('cancelled'));

    $reimported = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    expect($reimported->id)->not->toBe($purchase->id)
        ->and($reimported->status)->toBe('draft')
        ->and($reimported->metadata['nfe_access_key'])->toBe('43250396736350001242550000001734511486716475');
});

test('import xml permite reimportar após excluir compra em aberto', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    $this->delete(route('operation.purchases.destroy', $purchase->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    $reimported = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    expect($reimported)->not->toBeNull()
        ->and($reimported->metadata['nfe_access_key'])->toBe('43250396736350001242550000001734511486716475');

    withTenant(fn () => expect(CommercialDocument::query()->find($purchase->id))->toBeNull());
});

test('endpoint operation purchases import xml cria compra', function () {
    actingAsTenantUser();

    $response = $this->post(route('operation.purchases.import-xml'), [
        'xml' => gedoreXml(),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    withTenant(function () {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect($purchase)->not->toBeNull();
        expect((float) $purchase->total)->toBe(1954.33);

        $supplier = Partner::query()->where('document_digits', '96736350001242')->first();
        expect($supplier)->not->toBeNull();
        expect($supplier->is_supplier)->toBeTrue();
    });
});

test('import xml cria fornecedor e produtos automaticamente', function () {
    actingAsTenantUser();

    withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    withTenant(function () {
        expect(Partner::query()->where('document_digits', '96736350001242')->exists())->toBeTrue();
        expect(Product::query()->where('sku_key', '005521')->exists())->toBeTrue();
    });
});

test('confirmar compra importada gera contas a pagar com parcelas do xml', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    $this->post(route('operation.purchases.transition', $purchase->id), [
        'status' => 'approved',
    ])->assertRedirect();

    withTenant(function () use ($purchase) {
        $titles = FinancialTitle::query()
            ->where('commercial_document_id', $purchase->id)
            ->where('type', FinancialTitleType::Payable)
            ->orderBy('installment')
            ->get();

        expect($titles)->toHaveCount(3);
        expect(round((float) $titles[0]->amount, 2))->toBe(938.53);
        expect(round((float) $titles[1]->amount, 2))->toBe(507.82);
        expect(round((float) $titles[2]->amount, 2))->toBe(507.98);
        expect($titles[0]->due_date?->toDateString())->toBe('2025-04-24');
        expect($titles[0]->fiscal_document_id)->not->toBeNull();
    });
});

test('endpoint danfe retorna pdf para nf importada', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => app(PurchaseFromXmlImportService::class)->import(gedoreXml()));

    $fiscal = withTenant(fn () => FiscalDocument::query()
        ->where('commercial_document_id', $purchase->id)
        ->first());

    expect($fiscal)->not->toBeNull();

    $response = $this->get(route('fiscal.documents.danfe', $fiscal->id));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect(strlen($response->getContent()))->toBeGreaterThan(1000);
});
