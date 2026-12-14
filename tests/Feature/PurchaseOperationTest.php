<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\Tabs\PurchasesCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function purchaseFixtures(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();

        $supplier = Partner::query()->create([
            'name' => 'Fornecedor Teste '.uniqid(),
            'type' => 'pj',
            'is_supplier' => true,
        ]);

        $product = Product::query()->create([
            'sku' => 'PUR-'.uniqid(),
            'name' => 'Produto compra teste',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 80,
            'cost_price' => 50,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 20, 'reserved_quantity' => 0],
        );

        return compact('warehouse', 'supplier', 'product');
    });
}

test('compra com desconto e frete vazios grava zero', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'discount' => '',
        'freight_amount' => '',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    withTenant(function () {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect((float) $purchase->discount)->toBe(0.0)
            ->and((float) $purchase->freight_amount)->toBe(0.0);
    });
});

test('situação padrão da compra vem marcada no formulário', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.purchases.index'));

    $response->assertOk();

    $options = collect($response->original->getData()['page']['props']['createFormProps']['statusOptions']);
    $default = $options->firstWhere('is_default', true);

    expect($default['value'] ?? null)->toBe('draft');
});

test('compra em aberto não lança estoque nem contas a pagar', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $response = $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ]);

    $response->assertRedirect(route('operation.purchases.index'));

    withTenant(function () use ($product, $warehouse) {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect($purchase)->not->toBeNull();
        expect($purchase->status)->toBe('draft');
        expect($purchase->number)->not->toBeEmpty();

        expect(
            StockMovement::query()->where('reference_type', CommercialDocument::class)->where('reference_id', $purchase->id)->count()
        )->toBe(0);

        expect(
            FinancialTitle::query()->where('commercial_document_id', $purchase->id)->count()
        )->toBe(0);

        expect(
            (float) StockBalance::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $warehouse->id)
                ->value('quantity')
        )->toBe(20.0);
    });
});

test('compra confirmada lança estoque e contas a pagar', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'approved',
        'payment_terms' => 'cash',
        'payment_method' => 'PIX',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    withTenant(function () use ($product, $warehouse, $supplier) {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect($purchase->status)->toBe('approved');

        expect(
            StockMovement::query()->where('reference_id', $purchase->id)->where('type', 'entry')->count()
        )->toBe(1);

        expect(
            (float) StockBalance::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $warehouse->id)
                ->value('quantity')
        )->toBe(21.0);

        $payable = FinancialTitle::query()
            ->where('commercial_document_id', $purchase->id)
            ->where('type', FinancialTitleType::Payable)
            ->first();

        expect($payable)->not->toBeNull();
        expect((float) $payable->amount)->toBe(50.0);
        expect($payable->partner_id)->toBe($supplier->id);
        expect($payable->status)->toBe('open');
    });
});

test('compra confirmada parcelada gera N títulos', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'approved',
        'payment_terms' => 'installments',
        'installments_count' => 3,
        'payment_method' => 'Boleto',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 90],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    withTenant(function () {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect(
            FinancialTitle::query()->where('commercial_document_id', $purchase->id)->count()
        )->toBe(3);
    });
});

test('cancelar compra confirmada estorna estoque e títulos em aberto', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'approved',
        'payment_terms' => 'cash',
        'payment_method' => 'PIX',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ]);

    $purchaseId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseOrder)
        ->latest()
        ->value('id'));

    $this->post(route('commercial.documents.cancel', $purchaseId), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect();

    withTenant(function () use ($purchaseId, $product, $warehouse) {
        $purchase = CommercialDocument::query()->find($purchaseId);

        expect($purchase->status)->toBe('cancelled');

        expect(
            (float) StockBalance::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $warehouse->id)
                ->value('quantity')
        )->toBe(20.0);

        expect(
            FinancialTitle::query()
                ->where('commercial_document_id', $purchaseId)
                ->where('status', 'cancelled')
                ->count()
        )->toBeGreaterThan(0);
    });
});

test('transição draft para approved lança estoque e financeiro', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 25],
        ],
    ]);

    $purchaseId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseOrder)
        ->latest()
        ->value('id'));

    $this->post(route('operation.purchases.transition', $purchaseId), [
        'status' => 'approved',
    ])->assertRedirect();

    withTenant(function () use ($purchaseId, $product, $warehouse) {
        expect(
            (float) StockBalance::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $warehouse->id)
                ->value('quantity')
        )->toBe(22.0);

        expect(
            FinancialTitle::query()->where('commercial_document_id', $purchaseId)->count()
        )->toBe(1);
    });
});

test('cotação RFQ com N fornecedores é criada e convertida em compra', function () {
    actingAsTenantUser();
    ['supplier' => $supplierA, 'product' => $product] = purchaseFixtures();

    $supplierB = withTenant(fn () => Partner::query()->create([
        'name' => 'Fornecedor B '.uniqid(),
        'type' => 'pj',
        'is_supplier' => true,
    ]));

    $this->post(route('operation.purchase-quotes.store'), [
        'issue_date' => now()->toDateString(),
        'valid_until' => now()->addDays(7)->toDateString(),
        'supplier_ids' => [$supplierA->id, $supplierB->id],
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 0],
        ],
    ])->assertRedirect(route('operation.purchase-quotes.index'));

    $quote = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseQuote)
        ->with('parties')
        ->latest()
        ->first());

    expect($quote->parties)->toHaveCount(2);
    expect($quote->metadata['supplier_quotes'])->toHaveKeys([$supplierA->id, $supplierB->id]);

    $this->post(route('operation.purchase-quotes.supplier-quotes', $quote->id), [
        'supplier_quotes' => [
            $supplierA->id => [
                'items' => [
                    $product->id => ['unit_price' => 45, 'rejected' => false],
                ],
                'rejected' => false,
            ],
        ],
    ])->assertRedirect();

    $this->get(route('operation.purchase-quotes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('valueSummary.columns.total.value', 45)
            ->where('items.data.0.quoted_total', 45)
        );

    $response = $this->post(route('commercial.documents.convert', $quote->id), [
        'target_type' => CommercialDocumentType::PurchaseOrder->value,
        'supplier_id' => $supplierA->id,
    ]);

    $response->assertRedirect(route('operation.purchases.index'));

    withTenant(function () use ($quote, $supplierA) {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->where('parent_id', $quote->id)
            ->with('items', 'parties')
            ->first();

        expect($order)->not->toBeNull();
        expect($order->parties)->toHaveCount(1);
        expect($order->parties->first()->partner_id)->toBe($supplierA->id);
        expect((float) $order->items->first()->unit_price)->toBe(45.0);
        expect($quote->fresh()->status)->toBe('completed');
    });
});

test('cotação em aberto pode ser cancelada antes da conversão', function () {
    actingAsTenantUser();
    ['supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchase-quotes.store'), [
        'issue_date' => now()->toDateString(),
        'valid_until' => now()->addDays(7)->toDateString(),
        'supplier_ids' => [$supplier->id],
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 0],
        ],
    ])->assertRedirect(route('operation.purchase-quotes.index'));

    $quote = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseQuote)
        ->latest()
        ->first());

    $this->post(route('commercial.documents.cancel', $quote->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($quote) {
        expect($quote->fresh()->status)->toBe('cancelled');
    });
});

test('cotação convertida não pode ser cancelada nem excluída', function () {
    actingAsTenantUser();
    ['supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchase-quotes.store'), [
        'issue_date' => now()->toDateString(),
        'valid_until' => now()->addDays(7)->toDateString(),
        'supplier_ids' => [$supplier->id],
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 0],
        ],
    ]);

    $quote = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseQuote)
        ->latest()
        ->first());

    $this->post(route('operation.purchase-quotes.supplier-quotes', $quote->id), [
        'supplier_quotes' => [
            $supplier->id => [
                'items' => [
                    $product->id => ['unit_price' => 30, 'rejected' => false],
                ],
                'rejected' => false,
            ],
        ],
    ]);

    $this->post(route('commercial.documents.convert', $quote->id), [
        'target_type' => CommercialDocumentType::PurchaseOrder->value,
        'supplier_id' => $supplier->id,
    ]);

    $quoteId = $quote->id;

    $this->post(route('commercial.documents.cancel', $quoteId))
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');

    $this->delete(route('operation.purchase-quotes.destroy', $quoteId))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(CommercialDocument::query()->find($quoteId))->not->toBeNull());
});

test('cotação em aberto pode ser excluída', function () {
    actingAsTenantUser();
    ['supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchase-quotes.store'), [
        'issue_date' => now()->toDateString(),
        'valid_until' => now()->addDays(7)->toDateString(),
        'supplier_ids' => [$supplier->id],
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 0],
        ],
    ]);

    $quote = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseQuote)
        ->latest()
        ->first());

    $this->delete(route('operation.purchase-quotes.destroy', $quote->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(fn () => expect(CommercialDocument::query()->find($quote->id))->toBeNull());
});

test('compra em aberto pode ser excluída', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    $purchaseId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseOrder)
        ->latest()
        ->value('id'));

    $this->delete(route('operation.purchases.destroy', $purchaseId))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(fn () => expect(CommercialDocument::query()->find($purchaseId))->toBeNull());
});

test('compra confirmada não pode ser excluída', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'approved',
        'payment_terms' => 'cash',
        'payment_method' => 'PIX',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ]);

    $purchaseId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseOrder)
        ->latest()
        ->value('id'));

    $this->delete(route('operation.purchases.destroy', $purchaseId))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(CommercialDocument::query()->find($purchaseId))->not->toBeNull());
});

test('compra em aberto não pode ser cancelada', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ]);

    $purchaseId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::PurchaseOrder)
        ->latest()
        ->value('id'));

    $this->post(route('commercial.documents.cancel', $purchaseId), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');

    withTenant(function () use ($purchaseId) {
        expect(CommercialDocument::query()->find($purchaseId)?->status)->toBe('draft');
    });
});

test('status purchase confirmada possui flags de estoque e financeiro', function () {
    withTenant(function () {
        $approved = StatusDefinition::query()
            ->where('entity_type', EntityType::Purchase)
            ->where('key', 'approved')
            ->first();

        expect($approved)->not->toBeNull();
        expect($approved->affects_stock)->toBeTrue();
        expect($approved->affects_financial)->toBeTrue();
    });
});

test('compra manual persiste impostos por item no documento fiscal', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'include_taxes_in_total' => true,
        'items' => [
            [
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 100,
                'description' => 'Produto compra teste',
                'fiscal' => [
                    'cfop' => '1102',
                    'ncm' => '82041100',
                    'cst_icms' => '10',
                    'orig' => '0',
                    'taxes' => [
                        ['tax_code' => 'ICMS', 'base_amount' => 200, 'rate' => 4, 'amount' => 8],
                        ['tax_code' => 'ST', 'base_amount' => 300, 'rate' => 18, 'amount' => 54],
                        ['tax_code' => 'IPI', 'base_amount' => 200, 'rate' => 5, 'amount' => 10],
                        ['tax_code' => 'PIS', 'base_amount' => 192, 'rate' => 1.65, 'amount' => 3.17],
                        ['tax_code' => 'COFINS', 'base_amount' => 192, 'rate' => 7.6, 'amount' => 14.59],
                    ],
                ],
            ],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    withTenant(function () {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect($purchase)->not->toBeNull();
        expect($purchase->metadata['fiscal_document_id'] ?? null)->not->toBeNull();
        expect((float) ($purchase->metadata['tax_summary']['vST'] ?? 0))->toBe(54.0);
        expect((float) ($purchase->metadata['tax_summary']['vICMS'] ?? 0))->toBe(8.0);

        $fiscal = FiscalDocument::query()->find($purchase->metadata['fiscal_document_id']);
        expect($fiscal)->not->toBeNull();
        expect($fiscal->items)->toHaveCount(1);
        expect($fiscal->items->first()->cfop)->toBe('1102');
        expect($fiscal->items->first()->taxes->pluck('tax_code')->all())->toContain('ICMS', 'ST', 'IPI');
    });
});

test('compra manual atualiza impostos por item no documento fiscal', function () {
    actingAsTenantUser();
    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = purchaseFixtures();

    $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'include_taxes_in_total' => true,
        'items' => [
            [
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 100,
                'description' => 'Produto compra teste',
                'fiscal' => [
                    'cfop' => '1102',
                    'ncm' => '82041100',
                    'cst_icms' => '10',
                    'orig' => '0',
                    'taxes' => [
                        ['tax_code' => 'ICMS', 'base_amount' => 200, 'rate' => 4, 'amount' => 8],
                        ['tax_code' => 'ST', 'base_amount' => 300, 'rate' => 18, 'amount' => 54],
                        ['tax_code' => 'IPI', 'base_amount' => 200, 'rate' => 5, 'amount' => 10],
                        ['tax_code' => 'PIS', 'base_amount' => 192, 'rate' => 1.65, 'amount' => 3.17],
                        ['tax_code' => 'COFINS', 'base_amount' => 192, 'rate' => 7.6, 'amount' => 14.59],
                    ],
                ],
            ],
        ],
    ])->assertRedirect(route('operation.purchases.index'));

    withTenant(function () use ($warehouse, $supplier, $product) {
        $purchase = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->latest()
            ->first();

        expect($purchase)->not->toBeNull();

        $this->put(route('operation.purchases.update', $purchase->id), [
            'warehouse_id' => $warehouse->id,
            'partner_id' => $supplier->id,
            'issue_date' => now()->toDateString(),
            'include_taxes_in_total' => true,
            'freight_amount' => 15,
            'discount' => 5,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 100,
                    'description' => 'Produto compra teste',
                    'fiscal' => [
                        'cfop' => '1403',
                        'ncm' => '82041100',
                        'cst_icms' => '20',
                        'orig' => '0',
                        'taxes' => [
                            ['tax_code' => 'ICMS', 'base_amount' => 200, 'rate' => 4, 'amount' => 8],
                            ['tax_code' => 'ST', 'base_amount' => 300, 'rate' => 18, 'amount' => 72],
                            ['tax_code' => 'IPI', 'base_amount' => 200, 'rate' => 5, 'amount' => 10],
                            ['tax_code' => 'PIS', 'base_amount' => 192, 'rate' => 1.65, 'amount' => 3.17],
                            ['tax_code' => 'COFINS', 'base_amount' => 192, 'rate' => 7.6, 'amount' => 14.59],
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $purchase->refresh();
        expect((float) ($purchase->metadata['tax_summary']['vST'] ?? 0))->toBe(72.0);
        expect((float) ($purchase->metadata['tax_summary']['vFrete'] ?? 0))->toBe(15.0);
        expect((float) ($purchase->metadata['tax_summary']['vDesc'] ?? 0))->toBe(5.0);

        $fiscal = FiscalDocument::query()->find($purchase->metadata['fiscal_document_id']);
        expect($fiscal)->not->toBeNull();
        expect($fiscal->items->first()->cfop)->toBe('1403');
        expect($fiscal->items->first()->cst_icms)->toBe('20');
        expect((float) $fiscal->items->first()->taxes->firstWhere('tax_code', 'ST')->amount)->toBe(72.0);
    });
});

test('pedido confirmado não entra nos pedidos em aberto do cockpit', function () {
    actingAsTenantUser();

    $openOrders = fn () => collect(app(PurchasesCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'purchase_orders')['value'];
    $before = $openOrders();

    $supplier = Partner::query()->where('is_supplier', true)->first();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::PurchaseOrder,
        'status' => 'approved',
        'number' => 'PC-QA-APPROVED',
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $open = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::PurchaseOrder,
        'status' => 'draft',
        'number' => 'PC-QA-OPEN',
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);
    $open->attachParty($supplier->id, 'supplier');

    $drilldown = app(CockpitDrilldownService::class)->resolve('purchase_orders');
    $row = collect($drilldown['rows'])->firstWhere('number', 'PC-QA-OPEN');

    expect($openOrders())->toBe($before + 1)
        ->and(collect($drilldown['rows'])->pluck('number'))->not->toContain('PC-QA-APPROVED')
        ->and($row['partner'] ?? null)->toBe($supplier->name);
});
