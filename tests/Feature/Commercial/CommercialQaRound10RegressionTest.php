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
use App\Services\Commercial\AvailabilityInventory;
use App\Services\Commercial\AvailabilityService;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Services\Commercial\RentalService;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Operation\ShipmentService;
use App\Services\PrintLayouts\Assemblers\CommercialAssembler;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa10Warehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->orderBy('name')->firstOrFail();
}

function qa10Client(): Partner
{
    return Partner::query()
        ->where('is_client', true)
        ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))
        ->firstOrFail();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qa10Product(string $sku, float $stock, Warehouse $warehouse, array $attributes = []): Product
{
    $product = Product::query()->create(array_merge([
        'name' => 'Produto QA10 '.$sku,
        'sku' => $sku.'-'.Str::upper(Str::random(4)),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
        'sale_price' => 55,
        'unit' => 'UN',
    ], $attributes));

    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => $stock, 'reserved_quantity' => 0],
    );

    return $product;
}

function qa10Status(mixed $model): string
{
    $fresh = $model->fresh();

    return (string) ($fresh->status?->value ?? $fresh->status);
}

/**
 * @return array{0: PdvCashSession, 1: Product}
 */
function qa10OpenPdv(float $opening = 100): array
{
    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $account = FinancialAccount::query()->firstOrCreate(['name' => 'Caixa Filiais'], ['type' => 'cash', 'balance' => 0, 'active' => true]);
    $register = PdvRegister::query()->firstOrCreate(
        ['name' => 'Caixa QA10', 'branch_id' => $branch->id],
        ['code' => 'CXQA10', 'financial_account_id' => $account->id, 'active' => true],
    );

    PaymentMethod::query()->updateOrCreate(['name' => 'Dinheiro'], [
        'type' => 'cash', 'active' => true, 'auto_confirm' => 'always', 'available_pdv' => true, 'financial_account_id' => $account->id,
    ]);
    PaymentMethod::query()->updateOrCreate(['name' => 'Cheque QA10'], [
        'type' => 'other', 'active' => true, 'auto_confirm' => 'never', 'available_pdv' => true,
    ]);

    $product = Product::query()->create([
        'name' => 'Balcão QA10', 'sku' => 'QA10-PDV-'.Str::upper(Str::random(4)), 'control_mode' => ControlMode::QuantityTracked,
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
 * Locação aprovada com 1 item e o cliente informado (sem passar pela disponibilidade: o foco é o contrato).
 */
function qa10Rental(Product $product, Warehouse $warehouse, Partner $client, string $status = 'draft'): CommercialDocument
{
    $rental = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => $status,
        'number' => 'LOC-QA10-'.Str::upper(Str::random(5)),
        'branch_id' => $warehouse->branch_id,
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'subtotal' => 100,
        'total' => 100,
    ]);
    $rental->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'sort_order' => 0]);
    $rental->attachParty($client->id, 'customer');

    return $rental->fresh(['items', 'parties']);
}

test('QA2-COM-065: PDV com uma forma só não-dinheiro acima do total é recusado (o troco só sai do dinheiro)', function () {
    actingAsTenantUser();

    [$session, $product] = qa10OpenPdv(100);
    $sale = fn (string $method, float $amount) => $this->post(route('platform.pdv.finalize-sale'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55]],
        'payments' => [['payment_method' => $method, 'amount' => $amount]],
        'payment_method' => $method,
    ]);

    $sale('Cheque QA10', 70)->assertSessionHasErrors([
        'sale' => 'A soma dos pagamentos passa do total da venda em R$ 15,00, e o troco só pode sair do dinheiro (R$ 0,00 em dinheiro).',
    ]);
    expect(CommercialDocument::query()->where('pdv_session_id', $session->id)->count())->toBe(0);

    // Dinheiro sozinho acima do total segue valendo: o título é do total e o troco sai da gaveta.
    $sale('Dinheiro', 70)->assertSessionHasNoErrors();
    $created = CommercialDocument::query()->where('pdv_session_id', $session->id)->sole();

    expect((float) FinancialTitle::query()->where('commercial_document_id', $created->id)->sum('amount'))->toBe(55.0);

    // Cheque no valor exato continua aceito.
    $sale('Cheque QA10', 55)->assertSessionHasNoErrors();
    expect(CommercialDocument::query()->where('pdv_session_id', $session->id)->count())->toBe(2);
});

test('QA2-COM-066: devolução de venda de bem da frota devolve o próprio bem à frota e o cancelamento refaz a venda', function () {
    actingAsTenantUser();

    [$product, $asset, $warehouse, $client] = withTenant(function () {
        $warehouse = qa10Warehouse();
        $product = qa10Product('QA10-BAL', 0, $warehouse, ['control_mode' => ControlMode::Serialized, 'sale_price' => 380]);
        $asset = Asset::query()->create([
            'product_id' => $product->id, 'serial_number' => 'QA10-SN-'.Str::random(4), 'asset_tag' => 'QA10-PAT-'.Str::random(4),
            'status' => AssetStatus::Available->value, 'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id,
        ]);

        return [$product, $asset, $warehouse, qa10Client()];
    });

    $existing = withTenant(fn () => CommercialDocument::query()->withTrashed()->where('type', 'sale')->pluck('id')->all());
    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $client->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1, 'unit_price' => 380, 'total' => 380]],
    ])->assertSessionHasNoErrors();
    $sale = withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existing)->sole()->load('items'));

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa10Status($asset)))->toBe('sold');

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id,
        'is_exchange' => false,
        'warehouse_id' => $warehouse->id,
        'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]],
        'payment_terms' => 'cash',
        'refund_amount' => 0,
    ])->assertSessionHasNoErrors();

    $return = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->where('parent_id', $sale->id)->sole());

    withTenant(function () use ($asset, $return) {
        $fresh = $asset->fresh();
        $movements = StockMovement::query()->where('reference_id', $return->id)->get();

        expect(qa10Status($asset))->toBe('available')
            ->and($fresh->sold_at)->toBeNull()
            // A entrada é do próprio bem, na trilha de locação; o pool de venda não ganha unidade genérica.
            ->and($movements->where('track', StockMovementTrack::Rental)->where('asset_id', $asset->id)->sum('quantity'))->toEqual(1)
            ->and($movements->where('track', StockMovementTrack::Sale)->count())->toBe(0)
            ->and($return->items()->first()->asset_id)->toBe($asset->id);
    });

    // Cancelar a devolução refaz a venda do bem.
    $this->post(route('commercial.documents.cancel', $return), ['reason' => 'QA10 cancelamento da devolução'])->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa10Status($asset)))->toBe('sold')
        ->and(withTenant(fn () => $asset->fresh()->sold_at))->not->toBeNull();

    // Cancelar a venda devolve o bem uma vez só (trilha zerada).
    $this->post(route('commercial.documents.cancel', $sale), ['reason' => 'QA10 cancelamento da venda'])->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa10Status($asset)))->toBe('available')
        ->and(withTenant(fn () => (float) StockMovement::query()->where('asset_id', $asset->id)->sum('quantity')))->toEqual(0.0);
});

test('QA2-COM-066: devolução de bem que já voltou a ser locado não pode ser cancelada', function () {
    actingAsTenantUser();

    [$product, $asset, $warehouse, $client] = withTenant(function () {
        $warehouse = qa10Warehouse();
        $product = qa10Product('QA10-BAL2', 0, $warehouse, ['control_mode' => ControlMode::Serialized, 'sale_price' => 380]);
        $asset = Asset::query()->create([
            'product_id' => $product->id, 'serial_number' => 'QA10-SN2-'.Str::random(4), 'asset_tag' => 'QA10-PAT2-'.Str::random(4),
            'status' => AssetStatus::Available->value, 'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id,
        ]);

        return [$product, $asset, $warehouse, qa10Client()];
    });

    $existing = withTenant(fn () => CommercialDocument::query()->withTrashed()->where('type', 'sale')->pluck('id')->all());
    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $client->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1, 'unit_price' => 380, 'total' => 380]],
    ])->assertSessionHasNoErrors();
    $sale = withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existing)->sole()->load('items'));
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id, 'is_exchange' => false, 'warehouse_id' => $warehouse->id, 'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]], 'payment_terms' => 'cash', 'refund_amount' => 0,
    ])->assertSessionHasNoErrors();
    $return = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->where('parent_id', $sale->id)->sole());

    withTenant(fn () => Asset::query()->whereKey($asset->id)->update(['status' => AssetStatus::WithClient->value]));

    $this->post(route('commercial.documents.cancel', $return), ['reason' => 'QA10 tentativa'])->assertSessionHasErrors();
    expect(withTenant(fn () => qa10Status($return)))->not->toBe('cancelled')
        ->and(withTenant(fn () => qa10Status($asset)))->toBe('with_client');
});

test('QA2-COM-070: a criação da locação trava os produtos e relê o saldo livre dentro da transação', function () {
    actingAsTenantUser();

    [$product, $warehouse, $client] = withTenant(function () {
        $warehouse = qa10Warehouse();

        return [qa10Product('QA10-PON', 1, $warehouse), $warehouse, qa10Client()];
    });

    /*
     * Simula a outra requisição: entre a checagem de fora e a trava, uma locação concorrente grava o compromisso
     * da única unidade. Só a rechecagem feita depois da trava, dentro da transação, enxerga esse compromisso.
     */
    $guard = new class(app(AvailabilityService::class), app(AvailabilityInventory::class)) extends RentalAvailabilityGuard
    {
        /** @var list<array{level: int, products: list<string>}> */
        public array $locks = [];

        public ?Closure $beforeLock = null;

        public function lockProducts(iterable $productIds): void
        {
            $ids = collect($productIds)->filter()->values()->all();
            $this->locks[] = ['level' => DB::transactionLevel(), 'products' => $ids];

            if ($this->beforeLock !== null) {
                ($this->beforeLock)();
                $this->beforeLock = null;
            }

            parent::lockProducts($ids);
        }
    };
    $guard->beforeLock = function () use ($product, $warehouse) {
        $concurrent = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental, 'status' => 'draft', 'number' => 'LOC-QA10-CONC', 'total' => 10,
            'warehouse_id' => $warehouse->id,
        ]);
        OperationalCommitment::query()->create([
            'commercial_document_id' => $concurrent->id,
            'origin_document_id' => $concurrent->id,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'commitment_type' => CommitmentType::Rental,
            'availability_type' => AvailabilityType::Rented,
            'status' => 'active',
            'quantity' => 1,
            'start_date' => now()->addDays(4)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
        ]);
    };
    app()->instance(RentalAvailabilityGuard::class, $guard);

    $before = withTenant(fn () => CommercialDocument::query()->where('type', 'rental')->count());

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'branch_id' => $warehouse->branch_id,
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->addDays(4)->toDateString(),
        'end_date' => now()->addDays(6)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ])->assertSessionHasErrors(['items.0.quantity' => 'Saldo livre no período: 0; pedido: 1. Reduza a quantidade ou escolha outro período ou depósito.']);

    expect($guard->locks)->not->toBeEmpty()
        ->and($guard->locks[0]['level'])->toBeGreaterThan(0)
        ->and($guard->locks[0]['products'])->toBe([$product->id])
        // A recusada não grava nada (a "concorrente" simulada roda dentro da mesma transação e é desfeita junto).
        ->and(withTenant(fn () => CommercialDocument::query()->where('type', 'rental')->count()))->toBe($before);

    // A trava fora de transação é recusada (protege contra chamada que leia o saldo sem serializar).
    expect(fn () => withTenant(fn () => app(RentalAvailabilityGuard::class)->assertCanSaveLocked(['items' => []])))
        ->toThrow(LogicException::class);
});

test('QA2-FIN-010: parcelas guardam o bruto e a retenção da própria parcela', function () {
    actingAsTenantUser();

    withTenant(function () {
        $client = qa10Client();
        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'approved',
            'number' => 'VEN-QA10-'.Str::upper(Str::random(4)),
            'issue_date' => now()->toDateString(),
            'subtotal' => 110,
            'total' => 110,
            'metadata' => ['payment_terms' => 'installments', 'installments_count' => 3],
        ]);
        $sale->attachParty($client->id, 'customer');

        $titles = app(FinancialDocumentPostingService::class)
            ->postFromCommercialDocument($sale->fresh('parties'), statusKey: 'approved')
            ->sortBy('installment')
            ->values();

        expect($titles)->toHaveCount(3)
            ->and($titles->map(fn ($title) => (float) $title->amount)->all())->toBe([36.67, 36.67, 36.66])
            ->and($titles->map(fn ($title) => (float) $title->gross_amount)->all())->toBe([36.67, 36.67, 36.66])
            ->and(round($titles->sum(fn ($title) => (float) $title->gross_amount), 2))->toBe(110.0);
    });
});

test('QA2-FIN-011: título a pagar do reembolso da devolução nasce com o cliente da venda', function () {
    actingAsTenantUser();

    [$sale, $client] = withTenant(function () {
        $warehouse = qa10Warehouse();
        $product = qa10Product('QA10-DEV', 10, $warehouse);
        $client = qa10Client();
        PaymentMethod::query()->updateOrCreate(['name' => 'Transferência QA10'], ['active' => true, 'type' => 'other', 'auto_confirm' => 'never']);

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale, 'status' => 'approved', 'number' => 'VEN-QA10-'.Str::upper(Str::random(4)),
            'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'issue_date' => now()->toDateString(),
            'subtotal' => 55, 'total' => 55,
        ]);
        $sale->items()->create(['product_id' => $product->id, 'description' => $product->name, 'quantity' => 1, 'unit_price' => 55, 'total' => 55]);
        $sale->attachParty($client->id, 'customer');
        app(StockLedger::class)->recordSaleExit($product, $warehouse, 1, $sale, 'Saída por venda (NF-e)');

        return [$sale->fresh('items'), $client];
    });

    $this->post(route('operation.returns.store'), [
        'source_sale_id' => $sale->id, 'is_exchange' => false, 'warehouse_id' => $sale->warehouse_id, 'issue_date' => now()->toDateString(),
        'items' => [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]],
        'payment_terms' => 'cash', 'payment_method' => 'Transferência QA10', 'refund_amount' => 55,
    ])->assertSessionHasNoErrors();

    $refund = withTenant(fn () => FinancialTitle::query()
        ->where('type', FinancialTitleType::Payable->value)
        ->where('description', 'like', 'Devolução %')
        ->latest()
        ->firstOrFail());

    expect($refund->partner_id)->toBe($client->id)
        ->and((float) $refund->amount)->toBe(55.0);
});

test('QA2-COM-071: locação aprovada guarda o snapshot do cliente e a impressão não muda ao renomear o cadastro', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = qa10Warehouse();
        $product = qa10Product('QA10-SNAP', 5, $warehouse);
        $client = Partner::query()->create(['type' => 'pf', 'name' => 'Marcos QA10', 'document' => '100.002.108-46', 'is_client' => true]);
        $client->addresses()->create(['street' => 'Rua do Contrato', 'number' => '10', 'city' => 'Campinas', 'state' => 'SP', 'zip_code' => '13000000', 'is_primary' => true]);
        $rental = qa10Rental($product, $warehouse, $client);

        app(RentalService::class)->transition($rental, 'approved');

        $client->update(['name' => 'Marcos QA10 renomeado', 'document' => '529.982.247-25']);
        $client->addresses()->update(['street' => 'Rua Nova']);

        $printed = app(CommercialAssembler::class)->fromDocument($rental->fresh());

        expect($printed['parceiro']['nome'])->toBe('Marcos QA10')
            ->and($printed['parceiro']['documento'])->toContain('100.002.108-46')
            ->and($printed['parceiro']['logradouro'])->toBe('Rua do Contrato')
            ->and($rental->fresh()->metadata['customer_snapshot']['partner_id'])->toBe($client->id)
            ->and($rental->fresh('items')->items->first()->description)->toBe($product->name);

        // Reaberta, a locação volta a seguir o cadastro.
        app(RentalService::class)->transition($rental->fresh(), 'draft');
        expect(app(CommercialAssembler::class)->fromDocument($rental->fresh())['parceiro']['nome'])->toBe('Marcos QA10 renomeado');
    });
});

test('QA2-COM-073: retorno com data anterior ao envio do item é recusado', function () {
    actingAsTenantUser();

    [$rental, $product, $warehouse] = withTenant(function () {
        $warehouse = qa10Warehouse();
        $product = qa10Product('QA10-RET', 10, $warehouse);
        $rental = qa10Rental($product, $warehouse, qa10Client(), 'active');

        app(ShipmentService::class)->create([
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'occurred_at' => now()->subDays(2),
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        return [$rental, $product, $warehouse];
    });

    $payload = fn (string $date) => [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'returned_at' => $date,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'condition' => 'good']],
    ];

    $this->post(route('operation.rental-returns.store'), $payload(now()->subDays(6)->toDateString()))
        ->assertSessionHasErrors(['returned_at' => 'A data do retorno não pode ser anterior ao envio ('.now()->subDays(2)->format('d/m/Y').').']);

    expect(withTenant(fn () => CommercialDocument::query()->where('type', 'rental_return')->where('origin_document_id', $rental->id)->count()))->toBe(0);

    $this->post(route('operation.rental-returns.store'), $payload(now()->subDays(2)->toDateString()))->assertSessionHasNoErrors();
});

test('QA2-X-028: a segunda aprovação (duplo clique) é no-op, sem atividade em dobro', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = qa10Warehouse();
        $rental = qa10Rental(qa10Product('QA10-APR', 5, $warehouse), $warehouse, qa10Client());

        // Duas requisições com a locação lida em rascunho antes de qualquer uma gravar.
        $first = CommercialDocument::query()->findOrFail($rental->id);
        $second = CommercialDocument::query()->findOrFail($rental->id);

        app(RentalService::class)->transition($first, 'approved');
        app(RentalService::class)->transition($second, 'approved');

        expect(qa10Status($rental))->toBe('approved')
            ->and(Activity::query()
                ->where('subject_id', $rental->id)
                ->where('description', 'Status da locação alterado')
                ->count())->toBe(1);
    });
});

test('QA2-X-029: a próxima ação sugerida segue o caminho do contrato do doc 05', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = qa10Warehouse();
        $rental = qa10Rental(qa10Product('QA10-NEXT', 5, $warehouse), $warehouse, qa10Client());
        $machine = app(RentalStateMachine::class);
        $suggested = fn (string $status) => $machine->suggestedTransition(tap($rental->fresh(), fn ($doc) => $doc->status = $status));

        expect($suggested('draft'))->toBe(['value' => 'approved', 'label' => 'Aprovar'])
            ->and($suggested('approved'))->toBe(['value' => 'pending_signature', 'label' => 'Enviar para assinatura'])
            ->and($suggested('pending_signature'))->toBe(['value' => 'signed', 'label' => 'Marcar assinada'])
            ->and($suggested('signed'))->toBe(['value' => 'reserved', 'label' => 'Reservar'])
            ->and($suggested('reserved'))->toBe(['value' => 'in_preparation', 'label' => 'Iniciar preparação'])
            // Em preparação o próximo passo é operacional (Enviar), não uma transição.
            ->and($suggested('in_preparation'))->toBeNull()
            ->and($suggested('active'))->toBeNull();
    });
});

test('QA2-X-027: transição de compra para situação que a compra não tem não mostra a chave crua', function () {
    actingAsTenantUser();

    $purchase = withTenant(fn () => CommercialDocument::query()->create([
        'type' => CommercialDocumentType::PurchaseOrder, 'status' => 'draft', 'number' => 'PC-QA10-'.Str::random(4), 'total' => 10,
    ]));

    $message = $this->postJson(route('operation.purchases.transition', $purchase->id), ['status' => 'completed'])
        ->assertStatus(422)
        ->json('errors.status.0');

    expect($message)->toBe('Situação inexistente para compra.')
        ->and($message)->not->toContain('completed');

    expect($this->postJson(route('operation.purchases.transition', $purchase->id), ['status' => 'cancelled', 'reason' => 'QA10'])->json('errors.status.0'))
        ->toBe('Transição não permitida: Em aberto → Cancelada.');
});
