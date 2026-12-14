<?php

use App\Enums\AssetStatus;
use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Asset\AssetService;
use App\Services\Asset\AssetStateMachine;
use App\Services\Financial\SettlementService;
use App\Services\Fiscal\CertificateA1Service;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Fiscal\NfeMakeAdapter;
use App\Services\Operation\SaleBillingService;
use App\Services\Status\StatusWorkflowService;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/SaleBillingFixtures.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa7Warehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->orderBy('name')->firstOrFail();
}

function qa7Client(): Partner
{
    return Partner::query()
        ->where('is_client', true)
        ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))
        ->firstOrFail();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qa7Product(string $sku, float $stock = 0, ?Warehouse $warehouse = null, array $attributes = []): Product
{
    $product = Product::query()->create(array_merge([
        'name' => 'Produto QA7 '.$sku,
        'sku' => $sku.'-'.Str::upper(Str::random(4)),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
        'sale_price' => 10,
        'unit' => 'UN',
    ], $attributes));

    if ($warehouse !== null) {
        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $stock, 'reserved_quantity' => 0],
        );
    }

    return $product;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function qa7StoreSale(array $overrides): CommercialDocument
{
    $warehouse = withTenant(fn () => qa7Warehouse());
    $client = withTenant(fn () => qa7Client());
    $existing = withTenant(fn () => CommercialDocument::query()->withTrashed()->where('type', 'sale')->pluck('id')->all());

    test()->post(route('operation.sales.store'), array_merge([
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $client->id,
    ], $overrides))->assertSessionHasNoErrors()->assertRedirect();

    return withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existing)->sole());
}

function qa7Status(mixed $model): string
{
    $fresh = $model->fresh();

    return (string) ($fresh->status?->value ?? $fresh->status);
}

/**
 * @return array{0: Product, 1: Asset}
 */
function qa7FleetAsset(): array
{
    $warehouse = qa7Warehouse();
    $product = qa7Product('QA7-BET', 0, $warehouse, ['control_mode' => ControlMode::Serialized, 'sale_price' => 900]);
    $asset = Asset::query()->create([
        'product_id' => $product->id,
        'serial_number' => 'QA7-SN-'.Str::random(5),
        'asset_tag' => 'QA7-PAT-'.Str::random(5),
        'status' => AssetStatus::Available->value,
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
    ]);

    return [$product, $asset];
}

/**
 * Filial com endereço e inscrição para montar o XML da NF-e sem transmitir (como o NfeMakeAdapterTest).
 */
function qa7NfeBranchAndPartner(): array
{
    $branch = Branch::query()->firstOrFail();
    $branch->update([
        'crt' => 3,
        'document' => '11444777000161',
        'ibge_code' => '3550308',
        'state_registration' => '123456789012',
        'address' => [
            'street' => 'Rua da Filial', 'number' => '10', 'neighborhood' => 'Centro',
            'city' => 'Sao Paulo', 'state' => 'SP', 'zip_code' => '01001000',
        ],
    ]);
    $partner = Partner::query()->create(['type' => 'pj', 'name' => 'Cliente NF-e QA7', 'document' => '11444777000161', 'is_client' => true]);
    $partner->addresses()->create([
        'type' => 'main', 'street' => 'Rua do Cliente', 'number' => '50', 'neighborhood' => 'Centro', 'city' => 'Sao Paulo',
        'state' => 'SP', 'zip_code' => '01001000', 'ibge_code' => '3550308', 'is_primary' => true,
    ]);

    return [$branch, $partner];
}

/**
 * NF-e de uma venda com os títulos dados (valor, vencimento em dias a partir de hoje), sem transmitir.
 *
 * @param  list<array{0: float, 1: int}>  $installments
 */
function qa7SaleNfeXml(string $paymentType, array $installments): string
{
    [$branch, $partner] = qa7NfeBranchAndPartner();
    $total = round(array_sum(array_map(fn (array $installment) => $installment[0], $installments)), 2);
    $method = PaymentMethod::query()->create(['name' => 'QA7 '.$paymentType, 'type' => $paymentType, 'active' => true]);
    $product = Product::query()->create([
        'name' => 'Cimento', 'sku' => 'CIM-QA7-'.Str::random(4), 'control_mode' => ControlMode::QuantityTracked,
        'sale_enabled' => true, 'is_service' => false, 'origin' => '0',
    ]);
    $sale = CommercialDocument::query()->create([
        'type' => 'sale', 'status' => 'approved', 'number' => 'VEN-QA7-'.Str::upper(Str::random(3)),
        'branch_id' => $branch->id, 'issue_date' => now()->toDateString(), 'total' => $total,
        'metadata' => ['payment_method_id' => $method->id],
    ]);

    foreach ($installments as $index => [$amount, $days]) {
        FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value, 'status' => 'open', 'commercial_document_id' => $sale->id,
            'partner_id' => $partner->id, 'payment_method_id' => $method->id, 'description' => "Venda {$sale->number}",
            'amount' => $amount, 'due_date' => now()->addDays($days)->toDateString(),
            'installment' => $index + 1, 'installments_total' => count($installments),
        ]);
    }

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe, 'status' => 'draft', 'number' => '8001', 'series' => '1',
        'commercial_document_id' => $sale->id, 'partner_id' => $partner->id, 'branch_id' => $branch->id,
        'subtotal' => $total, 'total' => $total, 'gross_amount' => $total,
        'tax_snapshot' => ['cfop' => '5102', 'reform' => ['cst' => '000', 'class_trib' => '000001']],
    ]);
    $document->items()->create([
        'product_id' => $product->id, 'description' => 'Cimento', 'quantity' => 1, 'unit_price' => $total,
        'total' => $total, 'ncm' => '25232910', 'cfop' => '5102',
    ]);

    return app(NfeMakeAdapter::class)->build($document->fresh());
}

test('QA2-COM-055: cancelar venda (menu, painel e seletor) exige motivo e o grava', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa7Product('QA7-CANC', 20, qa7Warehouse()));
    $sale = qa7StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    $this->post(route('commercial.documents.cancel', $sale), [])
        ->assertSessionHasErrors(['reason' => 'Informe o motivo do cancelamento.']);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'cancelled'])
        ->assertSessionHasErrors(['reason' => 'Informe o motivo do cancelamento.']);
    expect(withTenant(fn () => qa7Status($sale)))->toBe('approved');

    // Seletor de situação configurável: "Cancelada" pede o comentário, que vira o motivo.
    $cancelOption = withTenant(fn () => collect(app(StatusWorkflowService::class)->availableTransitions($sale->fresh()))
        ->firstWhere('to.base', 'cancelled'));
    expect($cancelOption['requires_comment'] ?? null)->toBeTrue();

    $this->post(route('commercial.documents.cancel', $sale), ['reason' => 'Cliente desistiu da compra'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($sale) {
        expect(qa7Status($sale))->toBe('cancelled')
            ->and($sale->fresh()->metadata['cancellation']['reason'] ?? null)->toBe('Cliente desistiu da compra')
            ->and(Activity::query()->where('subject_id', $sale->id)->where('description', 'Registro cancelado: Cliente desistiu da compra')->exists())->toBeTrue();
    });
});

test('QA2-COM-055: cancelar O.S. (linha, lote e seletor) exige motivo e o grava', function () {
    actingAsTenantUser();

    [$first, $second] = withTenant(fn () => [
        CommercialDocument::query()->create(['type' => 'service_order', 'status' => 'open', 'number' => 'OS-QA7-1', 'subtotal' => 10, 'total' => 10]),
        CommercialDocument::query()->create(['type' => 'service_order', 'status' => 'open', 'number' => 'OS-QA7-2', 'subtotal' => 10, 'total' => 10]),
    ]);

    $this->post(route('operation.service-orders.bulk-cancel'), ['ids' => [$first->id, $second->id]])
        ->assertSessionHasErrors(['reason' => 'Informe o motivo do cancelamento.']);
    $this->post(route('operation.service-orders.cancel', $first), [])->assertSessionHasErrors('reason');
    $this->post(route('operation.service-orders.transition', $first), ['status' => 'cancelled'])->assertSessionHasErrors('reason');
    expect(withTenant(fn () => qa7Status($first)))->toBe('open');

    $this->post(route('operation.service-orders.bulk-cancel'), ['ids' => [$first->id, $second->id], 'reason' => 'Chamado aberto em duplicidade'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($first, $second) {
        foreach ([$first, $second] as $order) {
            expect(qa7Status($order))->toBe('cancelled')
                ->and($order->fresh()->metadata['cancellation']['reason'] ?? null)->toBe('Chamado aberto em duplicidade')
                ->and(Activity::query()->where('subject_id', $order->id)->where('description', 'Registro cancelado: Chamado aberto em duplicidade')->exists())->toBeTrue();
        }
    });
});

test('QA2-COM-056: aviso e trava de certificado da venda usam a filial da venda, não a principal', function () {
    actingAsTenantUser();

    [$main, $other] = withTenant(function () {
        $main = Branch::query()->where('is_main', true)->firstOrFail();
        $other = Branch::query()->create(['name' => 'Filial com certificado QA7', 'active' => true]);

        return [$main, $other];
    });

    $this->partialMock(CertificateA1Service::class, function ($mock) use ($other) {
        $mock->shouldReceive('setupRequirements')->andReturnUsing(fn (Branch $branch) => $branch->id === $other->id
            ? []
            : ['branch.certificate' => 'Configure o certificado digital A1 na filial antes de transmitir documentos fiscais.']);
    });

    withTenant(function () use ($main, $other) {
        $readiness = app(FiscalEmissionReadinessService::class);
        $saleOther = CommercialDocument::query()->create(['type' => 'sale', 'status' => 'approved', 'number' => 'VEN-QA7-B', 'branch_id' => $other->id, 'total' => 10]);
        $saleMain = CommercialDocument::query()->create(['type' => 'sale', 'status' => 'approved', 'number' => 'VEN-QA7-M', 'branch_id' => $main->id, 'total' => 10]);

        expect($readiness->summaryForInertia()['gaps'])->not->toBeEmpty()
            ->and(app(SaleBillingService::class)->presentation($saleOther)['fiscal_readiness']['branch_id'])->toBe($other->id)
            ->and(app(SaleBillingService::class)->presentation($saleOther)['fiscal_readiness']['gaps'])->toBe([])
            ->and(collect(app(SaleBillingService::class)->presentation($saleMain)['fiscal_readiness']['gaps'])->pluck('code')->all())->toBe(['certificate']);
    });
});

test('QA2-COM-057: NF-e rejeitada é reaproveitada com o mesmo número ao reabrir, aprovar e faturar', function () {
    withTenant(fn () => app(FiscalSettingService::class)->sync([
        'auto_emit_sale_nfe_mode' => '1',
        'auto_emit_service_order_nfse_mode' => '0',
    ]));
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $sale = qa7StoreSale([
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 25, 'total' => 25]],
    ]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    // A SEFAZ rejeitou a 8000 (cStat 182): número nunca autorizado.
    $rejected = withTenant(function () use ($sale) {
        $nfe = FiscalDocument::query()->where('commercial_document_id', $sale->id)->where('type', 'nfe')->sole();
        $nfe->update([
            'status' => 'rejected', 'number' => '8000', 'series' => '1', 'environment' => $nfe->branch?->fiscal_environment ?? 'homologation',
            'status_code' => '182', 'status_message' => 'Rejeição: CNPJ do Destinatário com situação irregular',
        ]);

        return $nfe->fresh();
    });

    // QA2-X-020: o painel da venda recebe o código e o motivo da rejeição.
    $primary = withTenant(fn () => app(SaleBillingService::class)->presentation($sale->fresh())['primary_fiscal']);
    expect($primary['status_code'])->toBe('182')
        ->and($primary['status_message'])->toBe('Rejeição: CNPJ do Destinatário com situação irregular');

    $sequenceBefore = withTenant(fn () => FiscalNumberSequence::query()->where('branch_id', $rejected->branch_id)->where('type', 'nfe')->value('next_number'));

    $this->post(route('operation.sales.reopen', $sale))->assertSessionHasNoErrors();
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    withTenant(function () use ($sale, $rejected) {
        $documents = FiscalDocument::query()->where('commercial_document_id', $sale->id)->where('type', 'nfe')->get();

        expect($documents)->toHaveCount(1)
            ->and($documents->first()->id)->toBe($rejected->id)
            ->and((string) $documents->first()->status)->toBe('draft')
            ->and($documents->first()->number)->toBe('8000')
            ->and($documents->first()->metadata['previous_rejections'][0]['status_code'] ?? null)->toBe('182');
    });

    $this->post(route('operation.sales.bill', $sale))->assertSessionHasNoErrors();

    withTenant(function () use ($sale, $rejected, $sequenceBefore) {
        $nfe = FiscalDocument::query()->where('commercial_document_id', $sale->id)->where('type', 'nfe')->sole();

        expect($nfe->id)->toBe($rejected->id)
            ->and((string) $nfe->status)->toBe('authorized')
            ->and($nfe->number)->toBe('8000')
            ->and(FiscalNumberSequence::query()->where('branch_id', $nfe->branch_id)->where('type', 'nfe')->value('next_number'))->toBe($sequenceBefore);
    });
});

test('QA2-COM-058: NF-e de venda em boleto parcelado leva fatura, duplicatas e tPag 15 com o total', function () {
    $xml = withTenant(fn () => qa7SaleNfeXml('bank_slip', [[40.55, 0], [40.55, 30], [40.56, 60]]));

    $nfe = simplexml_load_string($xml);
    $inf = $nfe->infNFe;

    expect((string) $inf->cobr->fat->vOrig)->toBe('121.66')
        ->and((string) $inf->cobr->fat->vLiq)->toBe('121.66')
        ->and(count($inf->cobr->dup))->toBe(3)
        ->and((string) $inf->cobr->dup[0]->nDup)->toBe('001')
        ->and((string) $inf->cobr->dup[2]->nDup)->toBe('003')
        ->and((string) $inf->cobr->dup[2]->vDup)->toBe('40.56')
        ->and((string) $inf->cobr->dup[1]->dVenc)->toBe(now()->addDays(30)->toDateString())
        ->and((string) $inf->pag->detPag->indPag)->toBe('1')
        ->and((string) $inf->pag->detPag->tPag)->toBe('15')
        ->and((string) $inf->pag->detPag->vPag)->toBe('121.66');
});

test('QA2-COM-058: NF-e de venda à vista em PIX sai sem duplicatas, com tPag 17 e o total', function () {
    $xml = withTenant(fn () => qa7SaleNfeXml('pix', [[50.30, 0]]));

    $inf = simplexml_load_string($xml)->infNFe;

    expect(isset($inf->cobr))->toBeFalse()
        ->and((string) $inf->pag->detPag->indPag)->toBe('0')
        ->and((string) $inf->pag->detPag->tPag)->toBe('17')
        ->and((string) $inf->pag->detPag->vPag)->toBe('50.30');
});

test('QA2-COM-059: o seletor do bem não vende; "Desfazer venda" só estorna uma saída de venda que existiu', function () {
    actingAsTenantUser();

    [$product, $asset] = withTenant(fn () => qa7FleetAsset());

    expect(withTenant(fn () => collect(app(AssetStateMachine::class)->availableTransitions($asset))->pluck('value')->all()))
        ->not->toContain('sold');

    $this->post(route('products.assets.transition', [$product, $asset]), ['status' => 'sold'])
        ->assertSessionHasErrors('status');
    expect(withTenant(fn () => qa7Status($asset)))->toBe('available')
        ->and(withTenant(fn () => StockMovement::query()->where('asset_id', $asset->id)->count()))->toBe(0);

    // Bem "Vendido" sem saída de venda (situação gravada fora da venda): o "Desfazer venda" recusa e não grava entrada.
    withTenant(fn () => Asset::query()->whereKey($asset->id)->update(['status' => AssetStatus::Sold->value]));
    $this->post(route('products.assets.reverse-sale', [$product, $asset]), ['reason' => 'QA7 sem saída'])
        ->assertSessionHasErrors(['reason' => AssetService::NO_SALE_EXIT_MESSAGE]);
    expect(withTenant(fn () => StockMovement::query()->where('asset_id', $asset->id)->count()))->toBe(0)
        ->and(withTenant(fn () => app(AssetService::class)->mistakenSaleReversal($asset->fresh())))->toBe(['allowed' => false, 'message' => AssetService::NO_SALE_EXIT_MESSAGE]);

    // Com a saída de uma venda (cancelada pelo código antigo, sem `asset_id`): estorna uma vez só.
    withTenant(function () use ($asset) {
        $oldSale = CommercialDocument::query()->create(['type' => 'sale', 'status' => 'cancelled', 'number' => 'VEN-QA7-OLD', 'total' => 900]);
        app(StockLedger::class)->recordAssetExit($asset->fresh(), StockMovementType::Exit, $oldSale, 'Venda do bem da frota');
    });

    $this->post(route('products.assets.reverse-sale', [$product, $asset]), ['reason' => 'Venda antiga cancelada'])
        ->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa7Status($asset)))->toBe('available')
        ->and(withTenant(fn () => (float) StockMovement::query()->where('asset_id', $asset->id)->sum('quantity')))->toEqual(0.0);

    withTenant(fn () => Asset::query()->whereKey($asset->id)->update(['status' => AssetStatus::Sold->value]));
    $this->post(route('products.assets.reverse-sale', [$product, $asset]), ['reason' => 'de novo'])
        ->assertSessionHasErrors(['reason' => AssetService::NO_SALE_EXIT_MESSAGE]);
    expect(withTenant(fn () => (float) StockMovement::query()->where('asset_id', $asset->id)->sum('quantity')))->toEqual(0.0);
});

test('QA2-X-018: busca de Baixas acha pelo documento de origem, pela descrição do título e pelo parceiro', function () {
    actingAsTenantUser();

    [$sale, $partnerName] = withTenant(function () {
        $partner = Partner::query()->create(['type' => 'pj', 'name' => 'Civil Sul QA7 Ltda', 'is_client' => true]);
        $sale = CommercialDocument::query()->create(['type' => 'sale', 'status' => 'approved', 'number' => 'VEN-QA7-46', 'total' => 62.98]);
        $title = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value, 'status' => 'open', 'commercial_document_id' => $sale->id,
            'partner_id' => $partner->id, 'description' => 'Venda VEN-QA7-46', 'amount' => 62.98, 'due_date' => now()->toDateString(),
        ]);
        app(SettlementService::class)->settle($title, ['amount' => 62.98, 'settled_at' => now()->toDateString(), 'notes' => 'sem pista']);

        return [$sale, $partner->name];
    });

    foreach (['VEN-QA7-46', 'Venda VEN-QA7-46', 'Civil Sul QA7'] as $search) {
        $this->get(route('financial.settlements.index', ['search' => $search]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('items.total', 1));
    }

    $this->get(route('financial.settlements.index', ['search' => 'nada-QA7-xyz']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('items.total', 0));
});

test('QA2-X-019: URL direta do bem abre Equipamentos com o bem no overlay', function () {
    actingAsTenantUser();

    [$product, $asset] = withTenant(fn () => qa7FleetAsset());

    $this->get(route('products.assets.show', [$product, $asset]))
        ->assertRedirect(route('products.equipments.index'))
        ->assertSessionHas('workspace_modal', ['type' => 'show', 'recordId' => $asset->id, 'data' => []]);

    // O overlay recarrega a listagem (rota .index, alvo válido do workspace) com _modal=show.
    $this->get(route('products.equipments.index', ['_modal' => 'show', '_record' => $asset->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('modalProps.record.id', $asset->id));
});

test('QA2-X-022: estorno em lote sem baixa ativa avisa que nada foi estornado', function () {
    actingAsTenantUser();

    [$open, $paid] = withTenant(function () {
        $open = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value, 'status' => 'open', 'description' => 'QA7 aberto', 'amount' => 40.55, 'due_date' => now()->toDateString(),
        ]);
        $paid = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable->value, 'status' => 'open', 'description' => 'QA7 pago', 'amount' => 10, 'due_date' => now()->toDateString(),
        ]);
        app(SettlementService::class)->settle($paid, ['amount' => 10, 'settled_at' => now()->toDateString()]);

        return [$open, $paid];
    });

    $this->post(route('financial.settlements.bulk-reverse'), ['ids' => [$open->id], 'reason' => 'Cancelamento de confirmação'])
        ->assertSessionHas('error', 'Nenhuma baixa para estornar: o título selecionado não tem baixa ativa.')
        ->assertSessionMissing('success');

    $this->post(route('financial.settlements.bulk-reverse'), ['ids' => [$open->id, $paid->id], 'reason' => 'Cancelamento de confirmação'])
        ->assertSessionHas('success', '1 recebimento estornado. 1 título sem baixa ativa foi ignorado.');
    expect(withTenant(fn () => qa7Status($paid)))->toBe('open');
});
