<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Services\Fiscal\NfeMakeAdapter;
use App\Services\Platform\PdvService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Caixa aberto na filial principal, com as formas de pagamento do balcão e um produto físico sem controle de estoque
 * (a venda conta como entregue e pode ser devolvida).
 *
 * @return array{0: PdvCashSession, 1: Product}
 */
function qa11OpenPdv(float $opening = 100, bool $nfce = false): array
{
    $branch = Branch::query()->where('is_main', true)->firstOrFail();

    if ($nfce) {
        $branch->update([
            'nfce_emission_enabled' => true,
            'crt' => 3,
            'document' => '11444777000161',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => [
                'street' => 'Rua da Filial', 'number' => '10', 'neighborhood' => 'Centro',
                'city' => 'Sao Paulo', 'state' => 'SP', 'zip_code' => '01001000',
            ],
        ]);
    }

    $account = FinancialAccount::query()->firstOrCreate(['name' => 'Caixa Filiais'], ['type' => 'cash', 'balance' => 0, 'active' => true]);
    $register = PdvRegister::query()->firstOrCreate(
        ['name' => 'Caixa QA11', 'branch_id' => $branch->id],
        ['code' => 'CXQA11', 'financial_account_id' => $account->id, 'active' => true],
    );

    PaymentMethod::query()->updateOrCreate(['name' => 'Dinheiro'], [
        'type' => 'cash', 'active' => true, 'auto_confirm' => 'always', 'available_pdv' => true, 'financial_account_id' => $account->id,
    ]);

    foreach ([
        ['Cheque', 'other'],
        ['Cartão de débito', 'card'],
        ['Cartão de crédito', 'card'],
        ['PIX', 'pix'],
    ] as [$name, $type]) {
        PaymentMethod::query()->updateOrCreate(['name' => $name], [
            'type' => $type, 'active' => true, 'auto_confirm' => 'never', 'available_pdv' => true,
        ]);
    }

    $product = Product::query()->create([
        'name' => 'Furadeira QA11', 'sku' => 'QA11-PDV-'.Str::upper(Str::random(4)), 'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => false, 'is_service' => false, 'sale_enabled' => true, 'pdv_enabled' => true, 'status' => 'active',
        'sale_price' => 55, 'origin' => '0',
    ]);

    test()->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => $opening,
        'post_to_financial' => false,
    ])->assertRedirect(route('platform.pdv.index'));

    return [PdvCashSession::query()->where('status', 'open')->where('pdv_register_id', $register->id)->firstOrFail(), $product];
}

/**
 * @param  list<array{payment_method: string, amount: float}>  $payments
 */
function qa11PdvSale(PdvCashSession $session, Product $product, array $payments, bool $transmit = true): CommercialDocument
{
    $before = CommercialDocument::query()->where('pdv_session_id', $session->id)->pluck('id')->all();

    test()->post(route('platform.pdv.finalize-sale'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55]],
        'payments' => $payments,
        'payment_method' => $payments[0]['payment_method'],
        'transmit' => $transmit,
    ])->assertSessionHasNoErrors();

    return CommercialDocument::query()->where('pdv_session_id', $session->id)->whereNotIn('id', $before)->sole();
}

/**
 * Monta (sem transmitir) o XML da NFC-e da venda do PDV no estado em que ela é emitida: venda em aberto, sem títulos.
 */
function qa11NfceXml(CommercialDocument $sale): SimpleXMLElement
{
    $consumer = Partner::query()->where('name', 'AO CONSUMIDOR QA11')->first()
        ?? Partner::query()->create(['type' => 'pf', 'name' => 'AO CONSUMIDOR QA11', 'document' => '00000000000', 'is_client' => true, 'ind_final' => true]);
    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfce, 'status' => 'draft', 'number' => '8002', 'series' => '1',
        'commercial_document_id' => $sale->id, 'partner_id' => $consumer->id, 'branch_id' => $sale->branch_id,
        'subtotal' => (float) $sale->total, 'total' => (float) $sale->total, 'gross_amount' => (float) $sale->total,
        'tax_snapshot' => ['cfop' => '5102'],
    ]);
    $document->items()->create([
        'product_id' => $sale->items->first()->product_id, 'description' => 'Furadeira', 'quantity' => 1,
        'unit_price' => (float) $sale->total, 'total' => (float) $sale->total, 'ncm' => '84672100', 'cfop' => '5102',
    ]);

    return simplexml_load_string(app(NfeMakeAdapter::class)->build($document->fresh()))->infNFe;
}

test('QA2-COM-076: NFC-e do PDV leva um detPag por forma real (cheque + dinheiro) e o troco em vTroco', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100, nfce: true);
    $sale = qa11PdvSale($session, $product, [
        ['payment_method' => 'Cheque', 'amount' => 35],
        ['payment_method' => 'Dinheiro', 'amount' => 30],
    ], transmit: false);

    expect((string) ($sale->status?->value ?? $sale->status))->toBe('draft')
        ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->count())->toBe(0);

    $inf = qa11NfceXml($sale->fresh('items'));

    expect(count($inf->pag->detPag))->toBe(2)
        ->and((string) $inf->pag->detPag[0]->tPag)->toBe('02')
        ->and((string) $inf->pag->detPag[0]->vPag)->toBe('35.00')
        ->and((string) $inf->pag->detPag[1]->tPag)->toBe('01')
        ->and((string) $inf->pag->detPag[1]->vPag)->toBe('30.00')
        ->and((string) $inf->pag->vTroco)->toBe('10.00')
        ->and((string) $inf->total->ICMSTot->vNF)->toBe('55.00');
});

test('QA2-COM-076: NFC-e com dinheiro único acima do total declara o recebido e o troco; a venda guarda os dois', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100, nfce: true);
    $sale = qa11PdvSale($session, $product, [['payment_method' => 'Dinheiro', 'amount' => 70]], transmit: false);

    expect((float) ($sale->metadata['received_amount'] ?? 0))->toBe(70.0)
        ->and((float) ($sale->metadata['change_amount'] ?? 0))->toBe(15.0);

    $inf = qa11NfceXml($sale->fresh('items'));

    expect(count($inf->pag->detPag))->toBe(1)
        ->and((string) $inf->pag->detPag->tPag)->toBe('01')
        ->and((string) $inf->pag->detPag->vPag)->toBe('70.00')
        ->and((string) $inf->pag->vTroco)->toBe('15.00');
});

test('QA2-COM-076: NFC-e com cartão de débito e PIX leva tPag 04 com o grupo card e tPag 17, sem troco', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100, nfce: true);
    $sale = qa11PdvSale($session, $product, [
        ['payment_method' => 'Cartão de débito', 'amount' => 25],
        ['payment_method' => 'PIX', 'amount' => 30],
    ], transmit: false);

    $inf = qa11NfceXml($sale->fresh('items'));

    expect(count($inf->pag->detPag))->toBe(2)
        ->and((string) $inf->pag->detPag[0]->tPag)->toBe('04')
        ->and((string) $inf->pag->detPag[0]->vPag)->toBe('25.00')
        ->and((string) $inf->pag->detPag[0]->card->tpIntegra)->toBe('2')
        ->and((string) $inf->pag->detPag[1]->tPag)->toBe('17')
        ->and((string) $inf->pag->detPag[1]->vPag)->toBe('30.00')
        ->and(isset($inf->pag->vTroco))->toBeFalse();

    // Cartão de crédito sozinho: tPag 03.
    $credit = qa11PdvSale($session, $product, [['payment_method' => 'Cartão de crédito', 'amount' => 55]], transmit: false);
    $creditInf = qa11NfceXml($credit->fresh('items'));

    expect((string) $creditInf->pag->detPag->tPag)->toBe('03')
        ->and((string) $creditInf->pag->detPag->vPag)->toBe('55.00')
        ->and((string) $creditInf->pag->detPag->card->tpIntegra)->toBe('2');
});

test('QA2-COM-076: pagamento múltiplo com troco em forma que não é dinheiro é recusado antes da NFC-e', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100, nfce: true);

    $this->post(route('platform.pdv.finalize-sale'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55]],
        'payments' => [['payment_method' => 'Cheque', 'amount' => 50], ['payment_method' => 'PIX', 'amount' => 20]],
        'payment_method' => 'Cheque',
        'transmit' => false,
    ])->assertSessionHasErrors('sale');

    expect(CommercialDocument::query()->where('pdv_session_id', $session->id)->count())->toBe(0);
});

test('QA2-FIN-012: devolução aberta pelo PDV entra na sessão aberta e o reembolso em dinheiro sai do esperado', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100);
    $sale = qa11PdvSale($session, $product, [['payment_method' => 'Dinheiro', 'amount' => 55]]);

    expect(app(PdvService::class)->calculateExpectedCashBalance($session->fresh()))->toBe(155.0);

    $this->get(route('platform.pdv.sales.return', $sale))
        ->assertRedirect(route('operation.returns.index'))
        ->assertSessionHas('workspace_modal', fn (array $modal) => ($modal['data']['pdv_session_id'] ?? null) === $session->id
            && ($modal['data']['source_sale_id'] ?? null) === $sale->id);

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id, 'is_exchange' => false, 'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
        'payment_terms' => 'cash', 'payment_method' => 'Dinheiro', 'refund_amount' => 55,
        'pdv_session_id' => $session->id,
    ])->assertSessionHasNoErrors();

    $return = CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->where('parent_id', $sale->id)->sole();
    $summary = app(PdvService::class)->sessionSummary($session->fresh());

    expect($return->pdv_session_id)->toBe($session->id)
        ->and($summary['sections']['returns']['paid'])->toBe(55.0)
        ->and($summary['expected_cash_balance'])->toBe(100.0);
});

test('QA2-FIN-012: devolução fora do PDV com reembolso em dinheiro não mexe em caixa nenhum', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100);
    $sale = qa11PdvSale($session, $product, [['payment_method' => 'Dinheiro', 'amount' => 55]]);

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id, 'is_exchange' => false, 'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
        'payment_terms' => 'cash', 'payment_method' => 'Dinheiro', 'refund_amount' => 55,
    ])->assertSessionHasNoErrors();

    $return = CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->where('parent_id', $sale->id)->sole();
    $summary = app(PdvService::class)->sessionSummary($session->fresh());

    expect($return->pdv_session_id)->toBeNull()
        ->and($summary['sections']['returns']['paid'])->toBe(0.0)
        ->and($summary['expected_cash_balance'])->toBe(155.0);
});

test('QA2-FIN-012: devolução do PDV num caixa já fechado é recusada', function () {
    actingAsTenantUser();

    [$session, $product] = qa11OpenPdv(100);
    $sale = qa11PdvSale($session, $product, [['payment_method' => 'Dinheiro', 'amount' => 55]]);
    $session->update(['status' => 'closed']);

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id, 'is_exchange' => false, 'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
        'payment_terms' => 'cash', 'payment_method' => 'Dinheiro', 'refund_amount' => 55,
        'pdv_session_id' => $session->id,
    ])->assertSessionHasErrors('items');

    expect(CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->where('parent_id', $sale->id)->count())->toBe(0);
});
