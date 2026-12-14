<?php

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\StockMovementTrack;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Financial\SettlementService;
use App\Services\Operation\SaleReturnService;
use App\Services\Platform\PdvService;
use App\Services\Stock\StockLedger;
use App\Services\Stock\StockPositionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa8Warehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->orderBy('name')->firstOrFail();
}

function qa8Product(string $sku, float $stock, Warehouse $warehouse, float $price = 55): Product
{
    $product = Product::query()->create([
        'name' => 'Produto QA8 '.$sku,
        'sku' => $sku.'-'.Str::upper(Str::random(4)),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => $price,
        'unit' => 'UN',
    ]);

    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => $stock, 'reserved_quantity' => 0],
    );

    return $product;
}

function qa8RefundPaymentMethod(): PaymentMethod
{
    return PaymentMethod::query()->updateOrCreate(
        ['name' => 'Dinheiro QA8'],
        [
            'active' => true,
            'type' => 'cash',
            'auto_confirm' => 'always',
            'financial_account_id' => FinancialAccount::query()->firstOrCreate(
                ['name' => 'Caixa QA8'],
                ['type' => 'cash', 'balance' => 0, 'active' => true],
            )->id,
        ],
    );
}

/**
 * Venda de {$quantity} × produto a R$ 55. Com $shipped > 0 grava a saída de estoque da venda (o que a NF-e faz).
 *
 * @param  list<float>  $installments  títulos a receber em aberto da venda (parcelas)
 */
function qa8Sale(Product $product, Warehouse $warehouse, string $status, float $quantity, float $shipped, array $installments = []): CommercialDocument
{
    $total = round($quantity * 55, 2);
    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => $status,
        'number' => 'VEN-QA8-'.Str::upper(Str::random(5)),
        'branch_id' => $warehouse->branch_id,
        'warehouse_id' => $warehouse->id,
        'issue_date' => now()->toDateString(),
        'subtotal' => $total,
        'total' => $total,
    ]);

    $sale->items()->create([
        'product_id' => $product->id,
        'description' => $product->name,
        'quantity' => $quantity,
        'unit_price' => 55,
        'total' => $total,
    ]);

    if ($shipped > 0) {
        app(StockLedger::class)->recordSaleExit($product, $warehouse, $shipped, $sale, 'Saída por venda (NF-e)');
    }

    foreach (array_values($installments) as $index => $amount) {
        FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable,
            'status' => 'open',
            'commercial_document_id' => $sale->id,
            'description' => "Venda {$sale->number} (".($index + 1).'/'.count($installments).')',
            'amount' => $amount,
            'gross_amount' => $amount,
            'paid_amount' => 0,
            'due_date' => now()->addMonths($index + 1)->toDateString(),
            'issue_date' => now()->toDateString(),
            'installment' => $index + 1,
            'installments_total' => count($installments),
        ]);
    }

    return $sale->fresh('items');
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function qa8ReturnPayload(CommercialDocument $sale, float $quantity, array $overrides = []): array
{
    return array_merge([
        'source_sale_id' => $sale->id,
        'is_exchange' => false,
        'warehouse_id' => $sale->warehouse_id,
        'issue_date' => now()->toDateString(),
        'items' => [
            ['sale_item_id' => $sale->items->first()->id, 'quantity' => $quantity],
        ],
        'payment_terms' => 'cash',
        'payment_method' => 'Dinheiro QA8',
    ], $overrides);
}

function qa8Balance(Product $product, Warehouse $warehouse): float
{
    return (float) StockBalance::query()
        ->where('product_id', $product->id)
        ->where('warehouse_id', $warehouse->id)
        ->value('quantity');
}

function qa8Status(mixed $model): string
{
    return $model->status instanceof BackedEnum ? $model->status->value : (string) $model->status;
}

function qa8ReturnOf(CommercialDocument $sale): ?CommercialDocument
{
    return CommercialDocument::query()
        ->where('type', CommercialDocumentType::SaleReturn)
        ->where('parent_id', $sale->id)
        ->latest()
        ->first();
}

test('QA2-COM-061: venda em rascunho, pendente ou aprovada sem saída não é devolvida nem aparece na busca', function () {
    actingAsTenantUser();

    [$warehouse, $draft, $pending, $approvedWithoutExit, $product] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = qa8Product('QA8-DEV-RASC', 83, $warehouse);
        qa8RefundPaymentMethod();

        return [
            $warehouse,
            qa8Sale($product, $warehouse, 'draft', 1, 0),
            qa8Sale($product, $warehouse, 'pending', 1, 0),
            qa8Sale($product, $warehouse, 'approved', 1, 0),
            $product,
        ];
    });

    foreach ([$draft, $pending, $approvedWithoutExit] as $sale) {
        $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1, ['refund_amount' => 0]))
            ->assertSessionHasErrors('items');

        $this->getJson(route('operation.returns.lookup-sale', ['id' => $sale->id]))->assertNotFound();
        $this->getJson(route('operation.returns.search-sales', ['search' => $sale->number]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    withTenant(function () use ($product, $warehouse) {
        expect(qa8Balance($product, $warehouse))->toBe(83.0)
            ->and(CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->whereIn('parent_id', CommercialDocument::query()->where('number', 'like', 'VEN-QA8-%')->pluck('id'))->count())->toBe(0);
    });
});

test('QA2-COM-061: devolução só até o que saiu do estoque menos o já devolvido', function () {
    actingAsTenantUser();

    [$warehouse, $product, $sale] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = qa8Product('QA8-DEV-PARC', 10, $warehouse);
        qa8RefundPaymentMethod();

        // Venda de 2 com só 1 saída (a outra ainda reservada).
        return [$warehouse, $product, qa8Sale($product, $warehouse, 'approved', 2, 1)];
    });

    $this->getJson(route('operation.returns.lookup-sale', ['id' => $sale->id]))
        ->assertOk()
        ->assertJsonPath('sale.items.0.shipped_quantity', 1)
        ->assertJsonPath('sale.items.0.available_quantity', 1);

    $this->getJson(route('operation.returns.search-sales', ['search' => $sale->number]))
        ->assertOk()
        ->assertJsonPath('data.0.number', $sale->number);

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 2, ['refund_amount' => 0]))
        ->assertSessionHasErrors(['items' => 'Quantidade devolvida excede o saldo disponível.']);

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1))
        ->assertRedirect(route('operation.returns.index'));

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1, ['refund_amount' => 0]))
        ->assertSessionHasErrors('items');

    withTenant(fn () => expect(qa8Balance($product, $warehouse))->toBe(10.0));
});

test('QA2-COM-063: devolução com efeito não se exclui; cancela com motivo e estorna estoque e reembolso', function () {
    actingAsTenantUser();

    [$warehouse, $product, $sale] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = qa8Product('QA8-DEV-CANC', 83, $warehouse);
        qa8RefundPaymentMethod();

        return [$warehouse, $product, qa8Sale($product, $warehouse, 'completed', 1, 1)];
    });

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1))
        ->assertRedirect(route('operation.returns.index'));

    $return = withTenant(fn () => qa8ReturnOf($sale));

    withTenant(function () use ($product, $warehouse, $return) {
        expect(qa8Balance($product, $warehouse))->toBe(83.0);
        // Reembolso em dinheiro, confirmado na hora.
        expect(FinancialTitle::query()->where('commercial_document_id', $return->id)->value('status'))->toBe('paid');
    });

    $this->delete(route('operation.returns.destroy', $return->id))->assertSessionHasErrors('delete');
    $this->post(route('operation.returns.bulk-destroy'), ['ids' => [$return->id]])->assertSessionHasErrors('delete');

    $this->post(route('commercial.documents.cancel', $return->id), [])->assertSessionHasErrors('reason');

    withTenant(function () use ($return, $product, $warehouse) {
        expect(CommercialDocument::query()->find($return->id))->not->toBeNull()
            ->and(qa8Status(CommercialDocument::query()->find($return->id)))->toBe('approved')
            ->and(qa8Balance($product, $warehouse))->toBe(83.0);
    });

    $this->post(route('commercial.documents.cancel', $return->id), ['reason' => 'QA8 devolução lançada por engano'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($return, $product, $warehouse, $sale) {
        $return = CommercialDocument::query()->findOrFail($return->id);

        expect(qa8Status($return))->toBe('cancelled')
            ->and($return->metadata['cancellation']['reason'])->toBe('QA8 devolução lançada por engano')
            ->and(qa8Balance($product, $warehouse))->toBe(82.0)
            ->and(FinancialTitle::query()->where('commercial_document_id', $return->id)->pluck('status')->all())->toBe(['cancelled']);

        $reversal = StockMovement::query()
            ->where('reference_id', $return->id)
            ->where('track', StockMovementTrack::Sale)
            ->where('quantity', '<', 0)
            ->first();

        expect($reversal)->not->toBeNull()
            ->and($reversal->notes)->toContain('QA8 devolução lançada por engano');

        // Cancelada, a devolução libera o saldo devolvível da venda.
        expect(app(SaleReturnService::class)->returnableItems($sale)->first()['available_quantity'])->toBe(1.0);
    });
});

test('QA2-COM-063: devolução está na lista de motivo obrigatório e o estoque consumido impede o cancelamento', function () {
    actingAsTenantUser();

    expect(EntityCancellationService::REASON_DOCUMENT_TYPES)
        ->toContain(CommercialDocumentType::SaleReturn);

    [$warehouse, $product, $sale] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = qa8Product('QA8-DEV-CONS', 0, $warehouse);
        StockBalance::query()->where('product_id', $product->id)->update(['quantity' => 1]);
        qa8RefundPaymentMethod();

        return [$warehouse, $product, qa8Sale($product, $warehouse, 'completed', 1, 1)];
    });

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1, ['refund_amount' => 0]))
        ->assertRedirect(route('operation.returns.index'));

    $return = withTenant(function () use ($sale, $product, $warehouse) {
        // A unidade devolvida foi vendida de novo.
        app(StockLedger::class)->recordSaleExit($product, $warehouse, 1, null, 'Outra venda');

        return qa8ReturnOf($sale);
    });

    $this->post(route('commercial.documents.cancel', $return->id), ['reason' => 'QA8 teste consumo'])
        ->assertSessionHasErrors('cancel');

    withTenant(fn () => expect(qa8Status(CommercialDocument::query()->find($return->id)))->toBe('approved'));
});

test('QA2-FIN-008: devolução de venda a prazo abate as parcelas em aberto (da mais distante) antes de reembolsar', function () {
    actingAsTenantUser();

    [$sale, $titles] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = qa8Product('QA8-DEV-PRAZO', 10, $warehouse);
        qa8RefundPaymentMethod();
        $sale = qa8Sale($product, $warehouse, 'completed', 2, 2, [36.67, 36.67, 36.66]);

        return [$sale, FinancialTitle::query()->where('commercial_document_id', $sale->id)->orderBy('installment')->get()];
    });

    $this->getJson(route('operation.returns.lookup-sale', ['id' => $sale->id]))
        ->assertOk()
        ->assertJsonPath('sale.open_receivable', 110);

    // Nada foi pago: o valor devolvido não pode virar reembolso.
    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1, ['refund_amount' => 55]))
        ->assertSessionHasErrors('items');

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1))
        ->assertRedirect(route('operation.returns.index'));

    $first = withTenant(function () use ($sale, $titles) {
        $return = qa8ReturnOf($sale);
        $fresh = fn (int $index) => FinancialTitle::query()->find($titles[$index]->id);

        expect($fresh(2)->status)->toBe('cancelled')
            ->and((float) $fresh(2)->amount)->toBe(0.0)
            ->and((float) $fresh(1)->amount)->toBe(18.33)
            ->and($fresh(1)->status)->toBe('open')
            ->and((float) $fresh(0)->amount)->toBe(36.67)
            ->and(FinancialTitle::query()->where('commercial_document_id', $return->id)->exists())->toBeFalse()
            ->and((float) $return->metadata['receivable_abatement_total'])->toBe(55.0)
            ->and((float) $return->metadata['refund_amount'])->toBe(0.0);

        return $return;
    });

    // O cliente paga a 1ª parcela; a segunda devolução abate o que resta em aberto e reembolsa o excedente.
    withTenant(function () use ($titles) {
        app(SettlementService::class)->settle(FinancialTitle::query()->find($titles[0]->id), [
            'financial_account_id' => FinancialAccount::query()->where('name', 'Caixa QA8')->value('id'),
            'amount' => 36.67,
            'settled_at' => now()->toDateString(),
        ]);
    });

    $this->post(route('operation.returns.store'), qa8ReturnPayload($sale, 1))
        ->assertRedirect(route('operation.returns.index'));

    withTenant(function () use ($sale, $titles, $first) {
        $second = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->whereKeyNot($first->id)
            ->sole();

        expect(FinancialTitle::query()->find($titles[1]->id)->status)->toBe('cancelled')
            ->and(FinancialTitle::query()->find($titles[0]->id)->status)->toBe('paid')
            ->and((float) $second->metadata['receivable_abatement_total'])->toBe(18.33)
            ->and((float) $second->metadata['refund_amount'])->toBe(36.67);

        $refund = FinancialTitle::query()->where('commercial_document_id', $second->id)->sole();
        expect($refund->type)->toBe(FinancialTitleType::Payable)
            ->and((float) $refund->amount)->toBe(36.67);
    });

    // Cancelar a primeira devolução desfaz o abatimento dela (a parcela 3 volta inteira).
    $this->post(route('commercial.documents.cancel', $first->id), ['reason' => 'QA8 desfaz abatimento'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($titles) {
        $third = FinancialTitle::query()->find($titles[2]->id);
        $secondTitle = FinancialTitle::query()->find($titles[1]->id);

        expect($third->status)->toBe('open')
            ->and((float) $third->amount)->toBe(36.66)
            ->and((float) $secondTitle->amount)->toBe(18.34)
            ->and($secondTitle->status)->toBe('open');
    });
});

/**
 * Caixa do PDV aberto com R$ {$opening} e produto de balcão (serviço, sem estoque) a R$ 55.
 *
 * @return array{0: PdvCashSession, 1: Product}
 */
function qa8OpenPdv(float $opening = 100): array
{
    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $account = FinancialAccount::query()->firstOrCreate(['name' => 'Caixa Filiais'], ['type' => 'cash', 'balance' => 0, 'active' => true]);
    $register = PdvRegister::query()->firstOrCreate(
        ['name' => 'Caixa QA8', 'branch_id' => $branch->id],
        ['code' => 'CXQA8', 'financial_account_id' => $account->id, 'active' => true],
    );

    PaymentMethod::query()->updateOrCreate(['name' => 'Dinheiro'], [
        'type' => 'cash', 'active' => true, 'auto_confirm' => 'always', 'available_pdv' => true, 'financial_account_id' => $account->id,
    ]);
    PaymentMethod::query()->updateOrCreate(['name' => 'Cheque QA8'], [
        'type' => 'other', 'active' => true, 'auto_confirm' => 'never', 'available_pdv' => true,
    ]);

    $product = Product::query()->create([
        'name' => 'Balcão QA8', 'sku' => 'QA8-PDV-'.Str::upper(Str::random(4)), 'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => false, 'is_service' => true, 'sale_enabled' => true, 'pdv_enabled' => true, 'status' => 'active', 'sale_price' => 55,
    ]);

    test()->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => $opening,
        'post_to_financial' => false,
    ])->assertRedirect(route('platform.pdv.index'));

    return [PdvCashSession::query()->where('status', 'open')->where('pdv_register_id', $register->id)->firstOrFail(), $product];
}

/**
 * @param  list<array{payment_method: string, amount: float}>|null  $payments
 * @param  array<string, mixed>  $extra
 */
function qa8PdvSale(Product $product, ?array $payments, array $extra = []): TestResponse
{
    return test()->post(route('platform.pdv.finalize-sale'), array_merge([
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55]],
        'payments' => $payments,
        'payment_method' => 'Dinheiro',
    ], $extra));
}

test('QA2-FIN-009: sangria maior que o saldo em dinheiro do caixa é recusada no campo', function () {
    actingAsTenantUser();

    [$session, $product] = qa8OpenPdv(100);
    qa8PdvSale($product, null)->assertSessionHasNoErrors();

    $this->post(route('platform.pdv.withdrawal', $session), ['amount' => 1000, 'post_to_financial' => false])
        ->assertSessionHasErrors(['amount' => 'A sangria não pode ser maior que o saldo em dinheiro do caixa: R$ 155,00.']);

    $this->postJson(route('platform.pdv.withdrawal', $session), ['amount' => 155.01, 'post_to_financial' => false])
        ->assertStatus(422)
        ->assertJsonValidationErrors('amount');

    expect($session->movements()->where('type', 'withdrawal')->count())->toBe(0);

    $this->post(route('platform.pdv.withdrawal', $session), ['amount' => 155, 'post_to_financial' => false])
        ->assertSessionHasNoErrors();

    expect(app(PdvService::class)->calculateExpectedCashBalance($session->fresh()))->toBe(0.0);
});

test('QA2-X-025: operações de caixa com mensagem em português e resumo com vendas em dinheiro e sangrias', function () {
    actingAsTenantUser();

    [$session, $product] = qa8OpenPdv(100);
    qa8PdvSale($product, null)->assertSessionHasNoErrors();

    $this->post(route('platform.pdv.withdrawal', $session), ['amount' => '', 'post_to_financial' => false])
        ->assertSessionHasErrors(['amount' => 'Informe o valor da sangria.']);

    $this->post(route('platform.pdv.withdrawal', $session), ['amount' => 'abc', 'post_to_financial' => false])
        ->assertSessionHasErrors('amount');
    expect(session('errors')->first('amount'))->toContain('valor')->not->toContain('amount');

    $this->post(route('platform.pdv.withdrawal', $session), ['amount' => 30, 'post_to_financial' => false])
        ->assertSessionHasNoErrors();

    $sections = app(PdvService::class)->sessionSummary($session->fresh())['sections'];

    expect((float) $sections['sales']['received'])->toBe(55.0)
        ->and((float) $sections['withdrawal']['total'])->toBe(30.0);
});

test('QA2-COM-064: PDV aceita pagamento múltiplo com troco só pela parte em dinheiro', function () {
    actingAsTenantUser();

    [$session, $product] = qa8OpenPdv(100);

    // Cheque 20 + Dinheiro 50 numa venda de 55: troco de 15 sai do dinheiro.
    qa8PdvSale($product, [
        ['payment_method' => 'Cheque QA8', 'amount' => 20],
        ['payment_method' => 'Dinheiro', 'amount' => 50],
    ])->assertSessionHasNoErrors();

    $sale = CommercialDocument::query()->where('pdv_session_id', $session->id)->latest()->firstOrFail();
    $titles = FinancialTitle::query()->where('commercial_document_id', $sale->id)->orderBy('installment')->get();

    expect($titles->pluck('amount')->map(fn ($amount) => (float) $amount)->all())->toBe([20.0, 35.0])
        ->and((float) $sale->fresh()->metadata['change_amount'])->toBe(15.0)
        ->and(app(PdvService::class)->calculateExpectedCashBalance($session->fresh()))->toBe(135.0);

    // O excedente que não cabe no dinheiro não vira troco.
    $before = CommercialDocument::query()->where('pdv_session_id', $session->id)->count();
    qa8PdvSale($product, [
        ['payment_method' => 'Cheque QA8', 'amount' => 70],
        ['payment_method' => 'Dinheiro', 'amount' => 10],
    ])->assertSessionHasErrors('sale');

    expect(CommercialDocument::query()->where('pdv_session_id', $session->id)->count())->toBe($before);
});

test('QA2-COM-060: transição proibida de compra e O.S. e cancelamento de venda finalizada no PDV respondem 422', function () {
    actingAsTenantUser();

    [$purchase, $serviceOrder] = withTenant(fn () => [
        CommercialDocument::query()->create(['type' => CommercialDocumentType::PurchaseOrder, 'status' => 'draft', 'number' => 'PC-QA8-'.Str::random(4), 'total' => 10]),
        CommercialDocument::query()->create(['type' => CommercialDocumentType::ServiceOrder, 'status' => 'cancelled', 'number' => 'OS-QA8-'.Str::random(4), 'total' => 10]),
    ]);

    $this->postJson(route('operation.purchases.transition', $purchase->id), ['status' => 'cancelled', 'reason' => 'QA8 teste'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');

    $this->postJson(route('operation.service-orders.transition', $serviceOrder->id), ['status' => 'completed'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');

    expect($this->postJson(route('operation.service-orders.transition', $serviceOrder->id), ['status' => 'completed'])->json('errors.status.0'))
        ->toStartWith('Transição não permitida: ')
        ->not->toContain('cancelled');

    [, $product] = qa8OpenPdv(100);
    qa8PdvSale($product, null)->assertSessionHasNoErrors();
    $sale = CommercialDocument::query()->whereNotNull('pdv_session_id')->latest()->firstOrFail();

    $this->postJson(route('platform.pdv.sales.cancel', $sale->id))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['sale' => 'Venda com financeiro lançado não pode ser cancelada pelo PDV.']);

    withTenant(fn () => expect(qa8Status($purchase->fresh()))->toBe('draft')
        ->and(qa8Status($serviceOrder->fresh()))->toBe('cancelled')
        ->and(qa8Status($sale->fresh()))->not->toBe('cancelled'));
});

test('QA2-FIN-007: busca de Baixas acha pelo CPF/CNPJ do parceiro com ou sem pontuação', function () {
    actingAsTenantUser();

    withTenant(function () {
        $partner = Partner::query()->create(['type' => 'pj', 'name' => 'Civil Sul QA8 Ltda', 'document' => '10.000.213/0001-77', 'is_client' => true]);
        $title = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value, 'status' => 'open', 'partner_id' => $partner->id,
            'description' => 'Título QA8 CNPJ', 'amount' => 62.98, 'due_date' => now()->toDateString(),
        ]);
        app(SettlementService::class)->settle($title, ['amount' => 62.98, 'settled_at' => now()->toDateString(), 'notes' => 'sem pista']);

        expect(Partner::query()->whereKey($partner->id)->value('document'))->toContain('.');
    });

    foreach (['10.000.213/0001-77', '10.000.213', '10000213000177', '0001-77'] as $search) {
        $this->get(route('financial.settlements.index', ['search' => $search]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('items.total', 1));
    }
});

test('QA2-X-024: venda de bem comprometido mostra a recusa no seletor da linha e o seletor marca o bem', function () {
    actingAsTenantUser();

    [$product, $free, $committed, $warehouse, $client] = withTenant(function () {
        $warehouse = qa8Warehouse();
        $product = Product::query()->create([
            'name' => 'Gerador QA8', 'sku' => 'QA8-GEN-'.Str::upper(Str::random(4)), 'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true, 'sale_enabled' => true, 'rental_enabled' => true, 'status' => 'active', 'sale_price' => 900,
        ]);
        $assets = collect([1, 2])->map(fn (int $index) => Asset::query()->create([
            'product_id' => $product->id, 'serial_number' => "QA8-SN-{$index}-".Str::random(4), 'asset_tag' => "QA8-PAT-{$index}-".Str::random(4),
            'status' => AssetStatus::Available->value, 'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id,
        ]));
        $rental = CommercialDocument::query()->create([
            'type' => 'rental', 'status' => 'approved', 'total' => 100, 'number' => 'LOC-QA8-'.Str::upper(Str::random(4)),
            'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
            'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(20)->toDateString(),
        ]);
        // A locação reservou o 2º bem.
        OperationalCommitment::query()->create([
            'commercial_document_id' => $rental->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'asset_id' => $assets[1]->id, 'commitment_type' => CommitmentType::Rental, 'availability_type' => AvailabilityType::Rented,
            'status' => 'active', 'quantity' => 1,
            'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(20)->toDateString(),
        ]);

        $client = Partner::query()->where('is_client', true)
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))->firstOrFail();

        return [$product, $assets[0], $assets[1], $warehouse, $client];
    });

    $fleet = withTenant(fn () => collect(app(StockPositionService::class)->positionsForProducts([$product->id], $warehouse->id, 'sale')[$product->id]['fleet_assets'])->keyBy('id'));

    expect($fleet[$committed->id]['committed'])->toBeTrue()
        ->and($fleet[$committed->id]['commitment_message'])->toStartWith('Bem comprometido com a locação LOC-QA8-')
        ->and($fleet[$free->id]['committed'])->toBeFalse();

    // Serviço antes do bem: a recusa aponta a linha certa do bem (índice 1), não o topo da lista.
    $service = withTenant(fn () => Product::query()->where('is_service', true)->first()
        ?? Product::query()->create(['name' => 'Serviço QA8', 'sku' => 'QA8-SRV-'.Str::random(4), 'is_service' => true, 'status' => 'active', 'sale_price' => 10]));

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $client->id,
        'items' => [
            ['product_id' => $service->id, 'quantity' => 1, 'unit_price' => 10],
            ['product_id' => $product->id, 'asset_id' => $committed->id, 'quantity' => 1, 'unit_price' => 900],
        ],
    ])->assertSessionHasErrors('items.1.asset_id')->assertSessionDoesntHaveErrors('items');

    expect(session('errors')->first('items.1.asset_id'))->toStartWith('Bem comprometido com a locação LOC-QA8-');
});
