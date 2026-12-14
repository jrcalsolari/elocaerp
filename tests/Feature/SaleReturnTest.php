<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function createSaleReturnFixture(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();

        $productA = Product::query()->create([
            'sku' => 'SR-A-'.uniqid(),
            'name' => 'Produto devolução A',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 120,
        ]);

        $productB = Product::query()->create([
            'sku' => 'SR-B-'.uniqid(),
            'name' => 'Produto troca B',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 80,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $productA->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 10, 'reserved_quantity' => 0],
        );

        StockBalance::query()->updateOrCreate(
            ['product_id' => $productB->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 20, 'reserved_quantity' => 0],
        );

        PaymentMethod::query()->updateOrCreate(
            ['name' => 'Dinheiro à Vista'],
            [
                'active' => true,
                'type' => 'cash',
                'auto_confirm' => 'always',
                'financial_account_id' => FinancialAccount::query()->firstOrCreate(
                    ['name' => 'Caixa teste devolução'],
                    ['type' => 'cash', 'balance' => 0, 'active' => true],
                )->id,
            ],
        );

        return compact('warehouse', 'productA', 'productB');
    });
}

test('devolução total de venda repõe estoque e gera estorno financeiro', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    $sale = withTenant(function () use ($warehouse, $productA) {
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-TEST-'.uniqid(),
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 120,
            'total' => 120,
        ]);

        $item = $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 1,
            'unit_price' => 120,
            'total' => 120,
        ]);

        app(StockLedger::class)->recordSaleExit(
            $productA,
            $warehouse,
            1,
            $sale,
        );

        return $sale->fresh('items');
    });

    $response = $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id,
        'is_exchange' => false,
        'warehouse_id' => $warehouse->id,
        'issue_date' => now()->toDateString(),
        'items' => [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ],
        'refund_amount' => 120,
        'payment_terms' => 'cash',
        'payment_method' => 'Dinheiro à Vista',
    ]);

    $response->assertRedirect(route('operation.returns.index'));

    withTenant(function () use ($sale, $productA, $warehouse) {
        $return = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->first();

        expect($return)->not->toBeNull();
        expect((float) $return->total)->toBe(120.0);

        $balance = StockBalance::query()
            ->where('product_id', $productA->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity');

        expect((float) $balance)->toBe(10.0);

        expect(
            FinancialTitle::query()
                ->where('commercial_document_id', $return->id)
                ->where('type', 'payable')
                ->exists()
        )->toBeTrue();

        $payable = FinancialTitle::query()
            ->where('commercial_document_id', $return->id)
            ->where('type', 'payable')
            ->first();

        expect($payable?->description)->toBe("Devolução {$return->number}");
        expect($payable?->status)->toBe('paid');
        expect((float) $payable?->amount)->toBe(120.0);
    });
});

test('devolução parcial recusa quantidade acima do saldo', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    $sale = withTenant(function () use ($warehouse, $productA) {
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-PART-'.uniqid(),
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 240,
            'total' => 240,
        ]);

        $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 2,
            'unit_price' => 120,
            'total' => 240,
        ]);

        return $sale->fresh('items');
    });

    $response = $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id,
        'is_exchange' => false,
        'warehouse_id' => $warehouse->id,
        'items' => [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 3],
        ],
        'refund_amount' => 360,
        'payment_terms' => 'cash',
        'payment_method' => 'Dinheiro à Vista',
    ]);

    $response->assertSessionHasErrors();
});

test('troca cria venda filha e estorna diferença', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA, 'productB' => $productB] = createSaleReturnFixture();

    $sale = withTenant(function () use ($warehouse, $productA) {
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-TR-'.uniqid(),
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 120,
            'total' => 120,
        ]);

        $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 1,
            'unit_price' => 120,
            'total' => 120,
        ]);

        app(StockLedger::class)->recordSaleExit(
            $productA,
            $warehouse,
            1,
            $sale,
        );

        return $sale->fresh('items');
    });

    $response = $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id,
        'is_exchange' => true,
        'warehouse_id' => $warehouse->id,
        'issue_date' => now()->toDateString(),
        'items' => [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ],
        'exchange_items' => [
            [
                'product_id' => $productB->id,
                'quantity' => 1,
                'unit_price' => 80,
                'discount' => 0,
            ],
        ],
        'refund_amount' => 40,
        'payment_terms' => 'cash',
        'payment_method' => 'Dinheiro à Vista',
    ]);

    $response->assertRedirect(route('operation.returns.index'));

    withTenant(function () use ($sale, $productB) {
        $return = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->first();

        expect($return)->not->toBeNull();
        expect($return->metadata['is_exchange'] ?? false)->toBeTrue();

        $exchangeSaleId = $return->metadata['exchange_sale_id'] ?? null;
        expect($exchangeSaleId)->not->toBeNull();

        $exchangeSale = CommercialDocument::query()->find($exchangeSaleId);
        expect($exchangeSale?->type)->toBe(CommercialDocumentType::Sale);
        expect((float) $exchangeSale?->total)->toBe(80.0);
        expect($exchangeSale?->items()->where('product_id', $productB->id)->exists())->toBeTrue();

        $refundTitle = FinancialTitle::query()
            ->where('commercial_document_id', $return->id)
            ->where('type', 'payable')
            ->first();

        expect((float) $refundTitle?->amount)->toBe(40.0);
        expect($refundTitle?->description)->toBe("Troca {$return->number}");
        expect($refundTitle?->status)->toBe('paid');

        $exchangeReceivable = FinancialTitle::query()
            ->where('commercial_document_id', $exchangeSaleId)
            ->where('type', 'receivable')
            ->first();

        expect($exchangeReceivable)->not->toBeNull();
        expect($exchangeReceivable?->status)->toBe('paid');
        expect((float) $exchangeReceivable?->amount)->toBe(80.0);
    });
});

test('lookup de venda retorna saldo devolvível por item', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    $sale = withTenant(function () use ($warehouse, $productA) {
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-LOOKUP-123',
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 120,
            'total' => 120,
        ]);

        $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 2,
            'unit_price' => 120,
            'total' => 240,
        ]);

        // QA2-COM-061: só o que saiu do estoque é devolvível.
        app(StockLedger::class)->recordSaleExit($productA, $warehouse, 2, $sale);

        return $sale;
    });

    $response = $this->get(route('operation.returns.lookup-sale', ['q' => 'VEN-LOOKUP-123']));

    $response->assertOk();
    $response->assertJsonPath('found', true);
    $response->assertJsonPath('sale.number', 'VEN-LOOKUP-123');
    $response->assertJsonPath('sale.items.0.available_quantity', 2);
});

test('busca de vendas para devolução aceita filtros TQL', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    withTenant(function () use ($warehouse, $productA) {
        CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-FILTER-AAA',
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-FILTER-BBB',
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 200,
            'total' => 200,
        ]);

        $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 1,
            'unit_price' => 200,
            'total' => 200,
        ]);

        // QA2-COM-061: a busca só oferece venda com saída de estoque.
        app(StockLedger::class)->recordSaleExit($productA, $warehouse, 1, $sale);
    });

    $response = $this->get(route('operation.returns.search-sales', [
        'search' => 'VEN-FILTER-BBB',
    ]));

    $response->assertOk();
    $response->assertJsonPath('data.0.number', 'VEN-FILTER-BBB');

    $response = $this->get(route('operation.returns.search-sales', [
        'tql' => 'total = 200',
    ]));

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('number'))->toContain('VEN-FILTER-BBB');
});

test('QA2-COM-063: devolução com efeito não se exclui; cancelar com motivo estorna títulos financeiros vinculados', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    $sale = withTenant(function () use ($warehouse, $productA) {
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-DEL-'.uniqid(),
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'subtotal' => 120,
            'total' => 120,
        ]);

        $sale->items()->create([
            'product_id' => $productA->id,
            'quantity' => 1,
            'unit_price' => 120,
            'total' => 120,
        ]);

        app(StockLedger::class)->recordSaleExit($productA, $warehouse, 1, $sale);

        return $sale->fresh('items');
    });

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id,
        'is_exchange' => false,
        'warehouse_id' => $warehouse->id,
        'issue_date' => now()->toDateString(),
        'items' => [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
        ],
        'refund_amount' => 120,
        'payment_terms' => 'cash',
        'payment_method' => 'Dinheiro à Vista',
    ])->assertRedirect(route('operation.returns.index'));

    $returnId = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::SaleReturn)
        ->where('parent_id', $sale->id)
        ->value('id'));

    expect($returnId)->not->toBeNull();

    $titleId = withTenant(fn () => FinancialTitle::query()
        ->where('commercial_document_id', $returnId)
        ->value('id'));

    expect($titleId)->not->toBeNull();

    $this->delete(route('operation.returns.destroy', $returnId))
        ->assertSessionHasErrors('delete');

    $this->post(route('commercial.documents.cancel', $returnId), ['reason' => 'Devolução lançada por engano'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($returnId, $titleId) {
        expect((string) CommercialDocument::query()->whereKey($returnId)->value('status'))->toBe('cancelled');
        expect(FinancialTitle::query()->whereKey($titleId)->value('status'))->toBe('cancelled');
    });
});

test('QA2-COM-063: cancelamento em lote de devoluções pede motivo e estorna títulos', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'productA' => $productA] = createSaleReturnFixture();

    $returnIds = [];

    foreach (['VEN-BULK-A', 'VEN-BULK-B'] as $saleNumber) {
        $sale = withTenant(function () use ($warehouse, $productA, $saleNumber) {
            $sale = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::Sale,
                'status' => 'approved',
                'number' => $saleNumber.'-'.uniqid(),
                'warehouse_id' => $warehouse->id,
                'issue_date' => now()->toDateString(),
                'subtotal' => 120,
                'total' => 120,
            ]);

            $sale->items()->create([
                'product_id' => $productA->id,
                'quantity' => 1,
                'unit_price' => 120,
                'total' => 120,
            ]);

            app(StockLedger::class)->recordSaleExit($productA, $warehouse, 1, $sale);

            return $sale->fresh('items');
        });

        $this->post(route('operation.returns.store'), [
            'source_sale_id' => $sale->id,
            'is_exchange' => false,
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'items' => [
                ['sale_item_id' => $sale->items->first()->id, 'quantity' => 1],
            ],
            'refund_amount' => 120,
            'payment_terms' => 'cash',
            'payment_method' => 'Dinheiro à Vista',
        ])->assertRedirect(route('operation.returns.index'));

        $returnIds[] = withTenant(fn () => CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->value('id'));
    }

    expect($returnIds)->toHaveCount(2);

    $titleIds = withTenant(fn () => FinancialTitle::query()
        ->whereIn('commercial_document_id', $returnIds)
        ->pluck('id')
        ->all());

    expect($titleIds)->toHaveCount(2);

    $this->post(route('operation.returns.bulk-destroy'), ['ids' => $returnIds])
        ->assertSessionHasErrors('delete');

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => $returnIds])
        ->assertSessionHasErrors('reason');

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => $returnIds, 'reason' => 'Lote lançado por engano'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($returnIds, $titleIds) {
        expect(CommercialDocument::query()->whereIn('id', $returnIds)->pluck('status')->map(fn ($status) => (string) ($status->value ?? $status))->unique()->all())->toBe(['cancelled']);

        foreach ($titleIds as $titleId) {
            expect(FinancialTitle::query()->whereKey($titleId)->value('status'))->toBe('cancelled');
        }
    });
});
