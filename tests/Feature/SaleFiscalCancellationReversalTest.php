<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\StockMovement;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Operation\SaleBillingService;
use Database\Seeders\DatabaseSeeder;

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

test('cancelar NF-e da venda estorna estoque e financeiro e reabre pedido para faturar', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture(50);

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

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    $fiscalId = withTenant(function () use ($sale, $product) {
        $sale = $sale->fresh(['fiscalDocuments']);
        $fiscal = $sale->fiscalDocuments->first();
        expect($fiscal)->not->toBeNull()
            ->and($fiscal->status)->toBe('authorized');

        expect(FinancialTitle::query()->where('commercial_document_id', $sale->id)->where('status', '!=', 'cancelled')->count())
            ->toBeGreaterThan(0);

        expect(StockMovement::query()
            ->where('reference_id', $sale->id)
            ->where('product_id', $product->id)
            ->where('track', StockMovementTrack::Sale)
            ->where('type', StockMovementType::Exit)
            ->exists())->toBeTrue();

        return $fiscal->id;
    });

    $this->from(route('fiscal.documents.index'))
        ->post(route('fiscal.documents.cancel', $fiscalId), [
            'reason' => 'Cancelamento de teste após emissão indevida da nota fiscal.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($sale, $product, $fiscalId) {
        $sale = $sale->fresh(['fiscalDocuments', 'financialTitles', 'items']);

        $cancelledFiscal = FiscalDocument::query()->find($fiscalId);

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status
            : CommercialDocumentStatus::from((string) $sale->status);

        expect($status)->toBe(CommercialDocumentStatus::Approved)
            ->and($cancelledFiscal?->status)->toBe('cancelled')
            ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->where('status', '!=', 'cancelled')->count())->toBe(0)
            ->and((float) StockMovement::query()
                ->where('reference_id', $sale->id)
                ->where('product_id', $product->id)
                ->where('track', StockMovementTrack::Sale)
                ->sum('quantity'))->toBe(0.0);

        $presentation = app(SaleBillingService::class)->presentation($sale);
        expect($presentation['can_bill'])->toBeTrue();
    });

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.bill', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($sale) {
        $sale = $sale->fresh(['fiscalDocuments']);

        $activeNfe = $sale->fiscalDocuments
            ->filter(fn (FiscalDocument $doc) => (string) $doc->status !== 'cancelled')
            ->count();

        expect($activeNfe)->toBeGreaterThanOrEqual(1)
            ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->where('status', '!=', 'cancelled')->count())
            ->toBeGreaterThan(0);
    });
});
