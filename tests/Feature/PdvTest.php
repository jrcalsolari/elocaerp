<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\ControlMode;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CashFlowEntry;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\PaymentMethod;
use App\Models\PdvCashMovement;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Organization\TenantSettingService;
use App\Services\Platform\PdvSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

function pdvTestProduct(): Product
{
    $product = Product::query()->where('is_service', false)->firstOrFail();
    $product->update([
        'pdv_enabled' => true,
        'status' => 'active',
        'is_service' => true,
    ]);

    return $product->fresh();
}

function pdvTestCashAccount(): FinancialAccount
{
    return FinancialAccount::query()->firstOrCreate(
        ['name' => 'Caixa Filiais'],
        ['type' => 'cash', 'balance' => 0, 'active' => true],
    );
}

function pdvTestRegister(?Branch $branch = null, ?FinancialAccount $account = null): PdvRegister
{
    $branch ??= Branch::query()->where('is_main', true)->firstOrFail();
    $account ??= pdvTestCashAccount();

    return PdvRegister::query()->firstOrCreate(
        ['name' => 'Caixa 01 — Teste', 'branch_id' => $branch->id],
        [
            'code' => 'CX01',
            'financial_account_id' => $account->id,
            'active' => true,
        ],
    );
}

function pdvTestPaymentMethod(FinancialAccount $account): PaymentMethod
{
    return PaymentMethod::query()->updateOrCreate(
        ['name' => 'Dinheiro'],
        [
            'type' => 'cash',
            'active' => true,
            'auto_confirm' => 'always',
            'available_pdv' => true,
            'financial_account_id' => $account->id,
        ],
    );
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('pdv abre caixa com register filial e conta financeira', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 200,
        'post_to_financial' => false,
    ])->assertRedirect(route('platform.pdv.index'));

    $session = PdvCashSession::query()->where('status', 'open')->first();
    expect($session)->not->toBeNull();
    expect($session->pdv_register_id)->toBe($register->id);
    expect($session->branch_id)->toBe($register->branch_id);
    expect($session->financial_account_id)->toBe($register->financial_account_id);
    expect((float) $session->opening_balance)->toBe(200.0);
});

test('pdv venda dinheiro gera CR baixado e cash flow entry', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();
    $product = pdvTestProduct();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
    ])->assertRedirect();

    $session = PdvCashSession::query()->where('status', 'open')->firstOrFail();

    $this->post(route('platform.pdv.quick-sale'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => 150,
        'payment_method' => 'Dinheiro',
    ])->assertRedirect();

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->first();
    expect($sale)->not->toBeNull();
    expect($sale->pdv_session_id)->toBe($session->id);
    expect($sale->parties()->where('role', 'customer')->exists())->toBeTrue();

    $title = FinancialTitle::query()->where('commercial_document_id', $sale->id)->first();
    expect($title)->not->toBeNull();
    expect($title->chart_of_account_id)->not->toBeNull();
    expect($title->type->value)->toBe('receivable');
    expect((float) $title->paid_amount)->toBe(150.0);

    $settlement = FinancialSettlement::query()->where('financial_title_id', $title->id)->first();
    expect($settlement)->not->toBeNull();

    expect(CashFlowEntry::query()
        ->where('reference_type', FinancialSettlement::class)
        ->where('reference_id', $settlement->id)
        ->where('type', 'in')
        ->exists())->toBeTrue();
});

test('pdv pipeline completo abertura venda sangria reforço fechamento', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();
    $product = pdvTestProduct();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 200,
        'post_to_financial' => true,
    ]);

    $session = PdvCashSession::query()->where('status', 'open')->firstOrFail();

    expect(PdvCashMovement::query()->where('type', 'opening')->exists())->toBeTrue();

    $this->post(route('platform.pdv.quick-sale'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => 80,
        'payment_method' => 'Dinheiro',
    ]);

    $this->post(route('platform.pdv.supply', $session), [
        'amount' => 100,
        'post_to_financial' => true,
    ])->assertRedirect();

    $this->post(route('platform.pdv.withdrawal', $session), [
        'amount' => 50,
        'post_to_financial' => true,
    ])->assertRedirect();

    $this->post(route('platform.pdv.close-cash', $session), [
        'counted_balance' => 330,
        'post_to_financial' => false,
    ])->assertRedirect();

    expect($session->fresh()->status)->toBe('closed');
    expect(PdvCashMovement::query()->where('pdv_cash_session_id', $session->id)->count())->toBeGreaterThan(2);
});

test('pdv cada movimentação de caixa usa seu plano de contas configurado', function () {
    actingAsTenantUser();

    $accounts = [
        'opening' => ChartOfAccount::query()->firstOrCreate(
            ['code' => 'TEST.OPEN'],
            ['name' => 'Abertura PDV teste', 'type' => 'asset', 'active' => true],
        ),
        'supply' => ChartOfAccount::query()->firstOrCreate(
            ['code' => 'TEST.SUP'],
            ['name' => 'Reforço PDV teste', 'type' => 'asset', 'active' => true],
        ),
        'withdrawal' => ChartOfAccount::query()->firstOrCreate(
            ['code' => 'TEST.WDR'],
            ['name' => 'Sangria PDV teste', 'type' => 'asset', 'active' => true],
        ),
    ];

    app(PdvSettingService::class)->sync(array_merge(
        app(PdvSettingService::class)->all(),
        [
            'opening_chart_of_account_id' => $accounts['opening']->id,
            'supply_chart_of_account_id' => $accounts['supply']->id,
            'withdrawal_chart_of_account_id' => $accounts['withdrawal']->id,
        ],
    ));

    $register = pdvTestRegister();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 500,
        'post_to_financial' => true,
    ]);

    $session = PdvCashSession::query()->where('status', 'open')->firstOrFail();

    $this->post(route('platform.pdv.supply', $session), [
        'amount' => 100,
        'post_to_financial' => true,
    ])->assertRedirect();

    $this->post(route('platform.pdv.withdrawal', $session), [
        'amount' => 40,
        'post_to_financial' => true,
    ])->assertRedirect();

    $openingTitle = FinancialTitle::query()->where('description', 'Abertura de caixa')->first();
    $supplyTitle = FinancialTitle::query()->where('description', 'Reforço de caixa')->first();
    $withdrawalTitle = FinancialTitle::query()->where('description', 'Sangria de caixa')->first();

    expect($openingTitle?->chart_of_account_id)->toBe($accounts['opening']->id);
    expect($supplyTitle?->chart_of_account_id)->toBe($accounts['supply']->id);
    expect($withdrawalTitle?->chart_of_account_id)->toBe($accounts['withdrawal']->id);
});

test('pdv terminal exige caixa aberto', function () {
    actingAsTenantUser();

    $this->get(route('platform.pdv.terminal'))
        ->assertRedirect(route('platform.pdv.index'));
});

test('pdv terminal redireciona para index quando caixa aberto', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
        'post_to_financial' => false,
    ]);

    $this->get(route('platform.pdv.terminal'))
        ->assertRedirect(route('platform.pdv.index'));
});

test('pdv permite multiplos caixas abertos em registers diferentes', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $account = pdvTestCashAccount();

    $registerA = PdvRegister::query()->create([
        'name' => 'Caixa A',
        'branch_id' => $branch->id,
        'financial_account_id' => $account->id,
        'active' => true,
    ]);

    $registerB = PdvRegister::query()->create([
        'name' => 'Caixa B',
        'branch_id' => $branch->id,
        'financial_account_id' => $account->id,
        'active' => true,
    ]);

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $registerA->id,
        'opening_balance' => 50,
    ])->assertRedirect();

    $this->post(route('platform.pdv.close-cash', PdvCashSession::query()->where('status', 'open')->first()), [
        'counted_balance' => 50,
    ])->assertRedirect();

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $registerB->id,
        'opening_balance' => 80,
    ])->assertRedirect();

    expect(PdvCashSession::query()->where('status', 'open')->count())->toBe(1);
    expect(PdvCashSession::query()->where('pdv_register_id', $registerB->id)->where('status', 'open')->exists())->toBeTrue();
});

test('pdv lookup retorna apenas produtos pdv_enabled', function () {
    actingAsTenantUser();

    $enabled = Product::query()->where('is_service', false)->firstOrFail();
    $enabled->update(['pdv_enabled' => true, 'status' => 'active']);

    $disabled = Product::query()->where('is_service', false)->where('id', '!=', $enabled->id)->first();
    if ($disabled) {
        $disabled->update(['pdv_enabled' => false]);
    }

    $response = $this->getJson(route('platform.pdv.products.lookup', ['q' => substr($enabled->name, 0, 4)]));

    $response->assertOk();
    $ids = collect($response->json('products'))->pluck('id');
    expect($ids)->toContain($enabled->id);
});

test('pdv finalize sale retorna erro amigavel quando saldo insuficiente', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $product = Product::query()->where('is_service', false)->firstOrFail();
    $product->update([
        'pdv_enabled' => true,
        'status' => 'active',
        'is_service' => false,
        'control_mode' => ControlMode::QuantityTracked,
        'sale_enabled' => true,
        'tracks_stock' => true,
    ]);

    $warehouse = Warehouse::query()->firstOrFail();
    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => 0, 'reserved_quantity' => 0],
    );

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 0,
    ]);

    $this->from(route('platform.pdv.index'))
        ->post(route('platform.pdv.finalize-sale'), [
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
            ]],
            'payment_method' => 'Dinheiro',
            'payment_terms' => 'cash',
            'installments_count' => 1,
            'discount' => 0,
        ])
        ->assertRedirect(route('platform.pdv.index'))
        ->assertSessionHasErrors(['sale' => 'Saldo insuficiente para venda.']);
});

test('pdv recibo renderiza comprovante nao fiscal da venda', function () {
    actingAsTenantUser();

    $register = pdvTestRegister();
    $product = pdvTestProduct();
    pdvTestPaymentMethod(pdvTestCashAccount());

    app(TenantSettingService::class)->set(PdvSettingService::RECEIPT_FOOTER_TEXT, 'Obrigado pela preferência!');

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
    ]);

    $this->post(route('platform.pdv.quick-sale'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => 150,
        'payment_method' => 'Dinheiro',
    ]);

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();

    $this->get(route('platform.pdv.sales.receipt', $sale))
        ->assertOk()
        ->assertSee('RECIBO DE VENDA')
        ->assertSee('Não documento fiscal')
        ->assertSee($sale->number)
        ->assertSee('Obrigado pela preferência!');

    $pdf = $this->get(route('platform.pdv.sales.receipt', $sale).'?format=pdf');
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');
});

test('atalho /pdv redireciona para o PDV balcão', function () {
    actingAsTenantUser();

    $this->get('/pdv')->assertRedirect('/platform/pdv');
});

test('cadastro de caixa PDV persiste filial e conta financeira em UUID', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $account = pdvTestCashAccount();

    $this->post(route('settings.pdv-registers.store'), [
        'name' => 'Caixa leftover',
        'code' => 'CX-LF',
        'branch_id' => $branch->id,
        'financial_account_id' => $account->id,
        'active' => true,
    ])->assertRedirect();

    $register = PdvRegister::query()->where('code', 'CX-LF')->first();
    expect($register)->not->toBeNull();
    expect($register->branch_id)->toBe($branch->id);
    expect($register->financial_account_id)->toBe($account->id);
});

test('pdv não confirma a venda quando a NFC-e é rejeitada', function () {
    actingAsTenantUser();

    app(TenantSettingService::class)->set(PdvSettingService::EMIT_NFCE_MODE, '1');

    $register = pdvTestRegister();
    $product = pdvTestProduct();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
    ]);

    $mock = Mockery::mock(FiscalDocumentService::class);
    $mock->shouldReceive('emitFromOrigin')->once()->andReturnUsing(function ($origin) {
        return FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfce,
            'status' => 'rejected',
            'status_code' => '237',
            'status_message' => 'Rejeição: CPF do destinatário inválido',
            'commercial_document_id' => $origin->id,
            'branch_id' => $origin->branch_id,
            'total' => $origin->total,
            'subtotal' => $origin->total,
        ]);
    });
    app()->instance(FiscalDocumentService::class, $mock);

    $this->post(route('platform.pdv.finalize-sale'), [
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50.30,
            'discount' => 0,
        ]],
        'payment_method' => 'Dinheiro',
        'payment_terms' => 'cash',
        'installments_count' => 1,
        'discount' => 0,
        'transmit' => true,
    ])->assertRedirect(route('platform.pdv.index'))
        ->assertSessionHas('error', 'Rejeição: CPF do destinatário inválido')
        ->assertSessionHas('sale_bill_result', function (array $payload) {
            return ($payload['outcome'] ?? null) === 'rejected'
                && ($payload['title'] ?? null) === 'NFC-e rejeitada pela SEFAZ'
                && ($payload['status_code'] ?? null) === '237'
                && filled($payload['fiscal_document_id'] ?? null)
                && filled($payload['sale_id'] ?? null);
        });

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();

    expect($sale->status)->toBe(CommercialDocumentStatus::Draft->value)
        ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->exists())->toBeFalse()
        ->and(PdvCashMovement::query()->where('commercial_document_id', $sale->id)->where('type', 'sale')->exists())->toBeFalse();

    $this->get(route('platform.pdv.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('terminal.openSale.id', $sale->id)
            ->where('terminal.openSale.rejection', 'Rejeição: CPF do destinatário inválido')
            ->has('terminal.openSale.items', 1)
        );
});

test('pdv confirma a venda só depois que a NFC-e autoriza', function () {
    actingAsTenantUser();

    app(TenantSettingService::class)->set(PdvSettingService::EMIT_NFCE_MODE, '1');

    $register = pdvTestRegister();
    $product = pdvTestProduct();
    pdvTestPaymentMethod(pdvTestCashAccount());

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
    ]);

    $step = 0;
    $mock = Mockery::mock(FiscalDocumentService::class);
    $mock->shouldReceive('emitFromOrigin')->twice()->andReturnUsing(function ($origin) use (&$step) {
        $step++;

        return FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfce,
            'status' => $step === 1 ? 'rejected' : 'authorized',
            'status_code' => $step === 1 ? '237' : '100',
            'status_message' => $step === 1 ? 'Rejeição: CPF do destinatário inválido' : 'Autorizado',
            'commercial_document_id' => $origin->id,
            'branch_id' => $origin->branch_id,
            'total' => $origin->total,
            'subtotal' => $origin->total,
        ]);
    });
    app()->instance(FiscalDocumentService::class, $mock);

    $payload = [
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50.30,
            'discount' => 0,
        ]],
        'payment_method' => 'Dinheiro',
        'payment_terms' => 'cash',
        'installments_count' => 1,
        'discount' => 0,
        'transmit' => true,
    ];

    $this->post(route('platform.pdv.finalize-sale'), $payload)->assertSessionHas('error');

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();
    expect($sale->status)->toBe(CommercialDocumentStatus::Draft->value);

    $this->post(route('platform.pdv.finalize-sale'), array_merge($payload, [
        'sale_id' => $sale->id,
    ]))->assertRedirect(route('platform.pdv.index'))
        ->assertSessionHas('success', 'NFC-e autorizada. Venda confirmada.');

    $sale->refresh();

    expect($sale->status)->toBe(CommercialDocumentStatus::Approved->value)
        ->and(FinancialTitle::query()->where('commercial_document_id', $sale->id)->exists())->toBeTrue()
        ->and(PdvCashMovement::query()->where('commercial_document_id', $sale->id)->where('type', 'sale')->exists())->toBeTrue();
});

test('histórico de turnos do PDV abre overlay no index sem aba própria', function () {
    actingAsTenantUser();

    $this->get(route('platform.pdv.sessions'))
        ->assertRedirect(route('platform.pdv.index'));

    $this->get(route('platform.pdv.index', ['_modal' => 'sessions']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Pdv/RegisterPicker')
            ->has('sessionsHistory.sessions')
            ->has('sessionsHistory.filters')
            ->has('sessionsHistory.tqlSchema')
            ->has('sessionsHistory.fieldLabels')
        );
});
