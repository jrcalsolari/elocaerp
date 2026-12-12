<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\StockBalance;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Operation\SaleBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Helpers/TenantHelpers.php';
require_once __DIR__.'/../Helpers/SaleBillingFixtures.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    withTenant(function () {
        app(FiscalSettingService::class)->sync([
            'auto_emit_sale_nfe_mode' => '1',
            'auto_emit_service_order_nfse_mode' => '0',
        ]);
    });
});

test('venda registrada na tela nasce em aberto', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $status = $sale->status instanceof CommercialDocumentStatus
        ? $sale->status->value
        : (string) $sale->status;

    expect($status)->toBe(CommercialDocumentStatus::Draft->value);

    $this->get(route('operation.sales.index', ['_modal' => 'show-sale', '_record' => $sale->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.sale.status', 'draft')
            ->where('modalProps.transitions', [
                ['value' => 'pending', 'label' => 'Pendente'],
                ['value' => 'approved', 'label' => 'Aprovada'],
                ['value' => 'cancelled', 'label' => 'Cancelada'],
            ])
        );
});

test('faturar venda em rascunho aprova gera NF-e e títulos financeiros', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'status' => CommercialDocumentStatus::Draft->value,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 25,
            'total' => 50,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success')
        ->assertSessionHas('sale_bill_result');

    expect(session('sale_bill_result')['outcome'] ?? null)->toBe('authorized')
        ->and(session('sale_bill_result')['sale_id'] ?? null)->toBe($sale->id);

    withTenant(function () use ($sale) {
        $sale = $sale->fresh(['fiscalDocuments', 'financialTitles']);

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status
            : CommercialDocumentStatus::from((string) $sale->status);

        expect($status)->toBe(CommercialDocumentStatus::Completed)
            ->and($sale->fiscalDocuments)->not->toBeEmpty()
            ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->count())->toBeGreaterThan(0);
    });
});

test('faturar venda com faltante de estoque é bloqueado', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture(3);

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_price' => 10,
            'total' => 100,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->latest()->first());

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('error');
});

test('faturar venda já faturada retorna erro', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'status' => CommercialDocumentStatus::Draft->value,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->latest()->first());

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('error');
});

test('venda aprovada que ainda pode faturar não oferece finalizar', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    withTenant(fn () => $sale->update(['status' => CommercialDocumentStatus::Approved->value]));

    $this->get(route('operation.sales.index', ['_modal' => 'show-sale', '_record' => $sale->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.billing.can_bill', true)
            ->where('modalProps.transitions', function ($transitions) {
                expect(collect($transitions)->pluck('value')->all())->not->toContain('completed');

                return true;
            })
        );

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.transition', $sale->id), [
            'status' => CommercialDocumentStatus::Completed->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    $status = withTenant(function () use ($sale) {
        $fresh = $sale->fresh();

        return $fresh->status instanceof CommercialDocumentStatus
            ? $fresh->status->value
            : (string) $fresh->status;
    });

    expect($status)->toBe(CommercialDocumentStatus::Approved->value);
});

test('painel da venda expõe props de faturamento', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
        ]],
    ]);

    $sale = withTenant(fn () => CommercialDocument::query()->latest()->first());

    $this->get(route('operation.sales.index', ['_modal' => 'show-sale', '_record' => $sale->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('modalProps.billing')
            ->where('modalProps.billing.can_bill', true)
        );
});

test('pré-NF-e e XML da venda não gravam documento nem baixam estoque', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 25,
            'total' => 50,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());
    $beforeDocs = withTenant(fn () => FiscalDocument::query()->count());
    $beforeBalance = withTenant(fn () => StockBalance::query()
        ->where('product_id', $product->id)
        ->where('warehouse_id', $warehouse->id)
        ->first());

    $danfe = $this->get(route('operation.sales.nfe.danfe', $sale->id));
    $danfe->assertOk();
    expect($danfe->headers->get('content-type'))->toContain('pdf')
        ->and($danfe->headers->get('content-disposition'))->toContain('pre-nfe-')
        ->and($danfe->getContent())->toStartWith('%PDF');

    $xml = $this->get(route('operation.sales.nfe.download', $sale->id));
    $xml->assertOk();
    expect($xml->headers->get('content-type'))->toContain('xml')
        ->and($xml->headers->get('content-disposition'))->toContain('pre-nfe-')
        ->and($xml->getContent())->toContain('<NFe')
        ->and($xml->getContent())->not->toContain('<nfeProc');

    withTenant(function () use ($beforeDocs, $beforeBalance, $product, $warehouse) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect(FiscalDocument::query()->count())->toBe($beforeDocs)
            ->and((float) $balance->quantity)->toBe((float) $beforeBalance->quantity)
            ->and((float) $balance->reserved_quantity)->toBe((float) $beforeBalance->reserved_quantity);
    });
});

test('pré-NF-e acima do limite do Lambda abre na tela pela URL assinada do bucket temporário', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    config(['filesystems.lambda_payload_limit' => 1]);

    $danfe = $this->get(route('operation.sales.nfe.danfe', $sale->id));
    $danfe->assertRedirect();

    $signedUrl = (string) $danfe->headers->get('Location');
    $fetched = Http::get($signedUrl);

    expect(urldecode($signedUrl))->toContain('response-content-disposition=inline')
        ->and($fetched->successful())->toBeTrue($fetched->body())
        ->and($fetched->header('Content-Type'))->toContain('pdf')
        ->and($fetched->body())->toStartWith('%PDF');
})->skip(fn () => getenv('AWS_ENDPOINT') === false || getenv('AWS_ENDPOINT') === '', 'AWS_ENDPOINT ausente.');

test('NF-e autorizada entrega DANFE e XML protocolados', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    $beforeDocs = withTenant(fn () => FiscalDocument::query()->count());

    $storedXml = withTenant(function () use ($sale) {
        $document = $sale->fresh()->fiscalDocuments()->where('status', 'authorized')->first();

        expect($document)->not->toBeNull()
            ->and($document->xml_content)->not->toBeEmpty();

        return $document->xml_content;
    });

    $xml = $this->get(route('operation.sales.nfe.download', $sale->id));
    $xml->assertOk();
    expect($xml->headers->get('content-disposition'))->toContain('filename="nfe-')
        ->and($xml->getContent())->toContain('<nfeProc')
        ->and($xml->getContent())->toContain('<protNFe')
        ->and($xml->getContent())->toContain('<cStat>100</cStat>')
        ->and($xml->getContent())->toContain(trim(substr($storedXml, (int) strpos($storedXml, '<NFe'))));

    $danfe = $this->get(route('operation.sales.nfe.danfe', $sale->id));
    $danfe->assertOk();
    expect($danfe->headers->get('content-type'))->toContain('pdf')
        ->and($danfe->headers->get('content-disposition'))->not->toContain('pre-nfe-')
        ->and($danfe->getContent())->toStartWith('%PDF');

    expect(withTenant(fn () => FiscalDocument::query()->count()))->toBe($beforeDocs);
});

test('feedback de faturamento rejeitado inclui codigo e motivo da SEFAZ', function () {
    $sale = new CommercialDocument([
        'id' => '00000000-0000-4000-8000-000000000001',
        'number' => 'VEN-99',
    ]);

    $fiscal = new FiscalDocument([
        'status' => 'rejected',
        'status_code' => '573',
        'status_message' => 'Rejeição: Duplicidade de NF-e',
    ]);

    $feedback = app(SaleBillingService::class)->buildBillFeedback($sale, $fiscal);

    expect($feedback)->toMatchArray([
        'outcome' => 'rejected',
        'sale_id' => $sale->id,
        'title' => 'NF-e rejeitada pela SEFAZ',
    ])->and($feedback['detail'])->toContain('573')
        ->and($feedback['detail'])->toContain('Duplicidade');
});
