<?php

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialTitle;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentConversionService;
use App\Services\Commercial\CommercialDocumentStatusService;
use App\Services\Operation\InspectionService;
use App\Services\Stock\SaleStockReservationService;
use App\Support\Commercial\QuotationItemClassifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa5Warehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->firstOrFail();
}

function qa5Client(): Partner
{
    return Partner::query()
        ->where('is_client', true)
        ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))
        ->firstOrFail();
}

function qa5Product(string $sku, float $stock = 0, ?Warehouse $warehouse = null, array $attributes = []): Product
{
    $product = Product::query()->create(array_merge([
        'name' => 'Produto QA5 '.$sku,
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

function qa5PaymentMethod(): PaymentMethod
{
    return PaymentMethod::query()->create(['name' => 'PIX QA5 '.Str::random(4), 'type' => 'pix', 'active' => true]);
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $attributes
 */
function qa5Quotation(array $items, array $attributes = [], ?Partner $client = null): CommercialDocument
{
    $quotation = CommercialDocument::query()->create(array_merge([
        'type' => 'quotation',
        'status' => 'draft',
        'number' => 'ORC-QA5-'.Str::upper(Str::random(5)),
        'issue_date' => now()->toDateString(),
        'subtotal' => collect($items)->sum('total'),
        'total' => collect($items)->sum('total'),
    ], $attributes));
    $quotation->parties()->create(['partner_id' => ($client ?? qa5Client())->id, 'role' => 'customer']);

    foreach ($items as $item) {
        $quotation->items()->create($item);
    }

    return $quotation->fresh(['items', 'parties']);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function qa5ConvertPayload(array $overrides = []): array
{
    return array_merge([
        'start_date' => now()->addDays(2)->toDateString(),
        'end_date' => now()->addDays(12)->toDateString(),
        'billing_next_due_date' => now()->addDays(30)->toDateString(),
        'billing_frequency' => '1 month',
        'billing_repeat_mode' => 'forever',
        'invoice_generate_days_before' => 5,
        'generate_first_invoice' => false,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function qa5StoreSale(array $overrides): CommercialDocument
{
    $warehouse = withTenant(fn () => qa5Warehouse());
    $client = withTenant(fn () => qa5Client());
    $existingSaleIds = withTenant(fn () => CommercialDocument::query()->withTrashed()->where('type', 'sale')->pluck('id')->all());

    test()->post(route('operation.sales.store'), array_merge([
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $client->id,
    ], $overrides))->assertSessionHasNoErrors()->assertRedirect();

    /** Determinístico: a venda criada é a única que não existia antes do POST (created_at pode empatar no mesmo segundo). */
    return withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existingSaleIds)->sole());
}

function qa5Status(CommercialDocument $document): string
{
    $fresh = $document->fresh();

    return (string) ($fresh->status?->value ?? $fresh->status);
}

test('QA2-COM-035: orçamento misto convertido não perde frete nem desconto (soma dos gerados = total do orçamento)', function () {
    actingAsTenantUser();

    $quotation = withTenant(function () {
        $warehouse = qa5Warehouse();
        $saleProduct = qa5Product('QA5-FRT-V', 20, $warehouse);
        $rentalProduct = qa5Product('QA5-FRT-L', 20, $warehouse);

        return qa5Quotation([
            ['product_id' => $saleProduct->id, 'description' => 'Venda', 'quantity' => 1, 'unit_price' => 349.99, 'total' => 349.99, 'commercial_intent' => 'sale'],
            ['product_id' => $rentalProduct->id, 'description' => 'Locação', 'quantity' => 2, 'unit_price' => 10, 'total' => 20, 'commercial_intent' => 'rental'],
        ], ['warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'discount' => 10, 'freight_amount' => 15.5, 'total' => 375.49]);
    });

    $this->from(route('commercial.quotations.index'))
        ->post(route('commercial.documents.convert', $quotation), qa5ConvertPayload([
            'payment_method_id' => withTenant(fn () => qa5PaymentMethod()->id),
        ]))
        ->assertSessionHasNoErrors();

    withTenant(function () use ($quotation) {
        $generated = CommercialDocument::query()->where('parent_id', $quotation->id)->get()->keyBy(fn ($doc) => $doc->type->value);

        expect($generated->keys()->sort()->values()->all())->toBe(['rental', 'sale'])
            ->and(round((float) $generated['sale']->freight_amount + (float) $generated['rental']->freight_amount, 2))->toBe(15.5)
            ->and((float) $generated['rental']->freight_amount)->toBeGreaterThan(0.0)
            ->and(round((float) $generated['sale']->discount + (float) $generated['rental']->discount, 2))->toBe(10.0)
            ->and(round((float) $generated['sale']->total + (float) $generated['rental']->total, 2))->toBe(375.49);
    });
});

test('QA2-COM-036: conversão com a origem já convertida por outra requisição é recusada (lock + releitura)', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = qa5Warehouse();
        $product = qa5Product('QA5-IDEM', 20, $warehouse);
        $quotation = qa5Quotation([
            ['product_id' => $product->id, 'description' => 'Venda', 'quantity' => 1, 'unit_price' => 55, 'total' => 55, 'commercial_intent' => 'sale'],
        ], ['warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id]);
        $stale = CommercialDocument::query()->findOrFail($quotation->id);
        $overrides = ['payment_method_id' => qa5PaymentMethod()->id];
        $service = app(CommercialDocumentConversionService::class);

        $service->convertQuotation($quotation, $overrides);

        // A segunda requisição carregou o orçamento antes da primeira terminar: em memória ainda está "draft".
        expect((string) ($stale->status?->value ?? $stale->status))->toBe('draft')
            ->and(fn () => $service->convertQuotation($stale, $overrides))
            ->toThrow(InvalidArgumentException::class, 'Este orçamento já foi convertido.')
            ->and(CommercialDocument::query()->where('parent_id', $quotation->id)->count())->toBe(1);
    });
});

test('QA2-COM-041: frete e observações internas da venda são gravados na criação e na edição', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-FRETE', 20, qa5Warehouse()));

    $sale = qa5StoreSale([
        'freight_amount' => 12.34,
        'internal_notes' => 'Entregar pela manhã',
        'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 55, 'total' => 110]],
    ]);

    withTenant(function () use ($sale) {
        $fresh = $sale->fresh();
        expect((float) $fresh->freight_amount)->toBe(12.34)
            ->and((float) $fresh->total)->toBe(122.34)
            ->and($fresh->metadata['internal_notes'] ?? null)->toBe('Entregar pela manhã');
    });

    $this->put(route('operation.sales.update', $sale), [
        'warehouse_id' => $sale->warehouse_id,
        'branch_id' => $sale->branch_id,
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'freight_amount' => 5,
        'internal_notes' => 'Ligar antes',
        'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 55, 'total' => 110]],
    ])->assertSessionHasNoErrors();

    withTenant(function () use ($sale) {
        $fresh = $sale->fresh();
        expect((float) $fresh->freight_amount)->toBe(5.0)
            ->and((float) $fresh->total)->toBe(115.0)
            ->and($fresh->metadata['internal_notes'] ?? null)->toBe('Ligar antes');
    });
});

test('QA2-COM-042: forma de pagamento vai ao título pelo id e o Editar altera a condição', function () {
    actingAsTenantUser();

    [$product, $method] = withTenant(fn () => [qa5Product('QA5-PGTO', 20, qa5Warehouse()), qa5PaymentMethod()]);

    $sale = qa5StoreSale([
        'payment_method' => $method->id,
        'payment_method_id' => $method->id,
        'payment_terms' => 'installments',
        'installments_count' => 3,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 90, 'total' => 90]],
    ]);

    $this->put(route('operation.sales.update', $sale), [
        'warehouse_id' => $sale->warehouse_id,
        'branch_id' => $sale->branch_id,
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'payment_method_id' => $method->id,
        'payment_method' => $method->id,
        'payment_terms' => 'cash',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 90, 'total' => 90]],
    ])->assertSessionHasNoErrors();

    withTenant(function () use ($sale, $method) {
        $metadata = $sale->fresh()->metadata;
        expect($metadata['payment_method_id'] ?? null)->toBe($method->id)
            ->and($metadata['payment_terms'] ?? null)->toBe('cash')
            ->and($metadata)->not->toHaveKey('installments_count');
    });

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    withTenant(function () use ($sale, $method) {
        $titles = FinancialTitle::query()->where('commercial_document_id', $sale->id)->where('status', '!=', 'cancelled')->get();
        expect($titles)->toHaveCount(1)
            ->and($titles->first()->payment_method_id)->toBe($method->id);
    });
});

test('QA2-COM-043: venda só reserva o que não está comprometido com locação (RN-PRD-05)', function () {
    actingAsTenantUser();

    $product = withTenant(function () {
        $warehouse = qa5Warehouse();
        $product = qa5Product('QA5-ESC', 4, $warehouse);
        $rental = CommercialDocument::query()->create([
            'type' => 'rental', 'status' => 'draft', 'number' => 'LOC-QA5', 'total' => 30, 'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
            'start_date' => now()->toDateString(), 'end_date' => now()->addDays(7)->toDateString(),
        ]);
        OperationalCommitment::query()->create([
            'commercial_document_id' => $rental->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
            'commitment_type' => CommitmentType::Rental, 'availability_type' => AvailabilityType::Rented,
            'status' => 'active', 'quantity' => 3,
            'start_date' => now()->toDateString(), 'end_date' => now()->addDays(7)->toDateString(),
        ]);

        return $product;
    });

    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 10, 'total' => 30]]]);

    withTenant(function () use ($sale, $product) {
        $item = $sale->fresh('items')->items->first();
        $balance = StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $sale->warehouse_id)->first();

        expect((float) $item->reserved_quantity)->toEqual(1.0)
            ->and((float) $item->shortage_quantity)->toEqual(2.0)
            ->and((float) $balance->reserved_quantity)->toEqual(1.0)
            ->and(app(SaleStockReservationService::class)->saleFreeQuantity($product, Warehouse::query()->findOrFail($sale->warehouse_id)))->toEqual(0.0);
    });
});

test('QA2-COM-044: bem da frota fica no item, só vira vendido na aprovação e volta ao reabrir ou cancelar', function () {
    actingAsTenantUser();

    [$product, $asset] = withTenant(function () {
        $warehouse = qa5Warehouse();
        $product = qa5Product('QA5-BET', 0, $warehouse, ['control_mode' => ControlMode::Serialized, 'sale_price' => 350]);
        $asset = Asset::query()->create([
            'product_id' => $product->id, 'serial_number' => 'QA5-BET-SN', 'asset_tag' => 'QA5-BET-001',
            'status' => AssetStatus::Available->value, 'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id,
        ]);

        return [$product, $asset];
    });

    $assetStatus = fn () => withTenant(fn () => (string) ($asset->fresh()->status?->value ?? $asset->fresh()->status));
    $netExit = fn (CommercialDocument $sale) => withTenant(fn () => (float) StockMovement::query()
        ->where('asset_id', $asset->id)->where('reference_id', $sale->id)->sum('quantity'));

    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1, 'unit_price' => 350, 'total' => 350]]]);

    expect(withTenant(fn () => $sale->fresh('items')->items->first()->asset_id))->toBe($asset->id)
        ->and($assetStatus())->toBe('available');

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    expect($assetStatus())->toBe('sold')->and($netExit($sale))->toEqual(-1.0);

    $this->post(route('operation.sales.reopen', $sale))->assertSessionHas('success');
    expect($assetStatus())->toBe('available')->and($netExit($sale))->toEqual(0.0);

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    expect($assetStatus())->toBe('sold');

    $this->post(route('commercial.documents.cancel', $sale), ['reason' => 'QA5 cancelamento'])->assertSessionHasNoErrors();
    expect($assetStatus())->toBe('available')
        ->and($netExit($sale))->toEqual(0.0)
        ->and(withTenant(fn () => $asset->fresh()->sold_at))->toBeNull();

    // Item com bem vende uma unidade (o próprio bem).
    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $sale->warehouse_id, 'branch_id' => $sale->branch_id, 'partner_id' => withTenant(fn () => qa5Client()->id),
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 2, 'unit_price' => 350]],
    ])->assertSessionHasErrors(['items.0.quantity' => 'Item com bem da frota tem quantidade 1.']);

    // O form de venda recebe os bens disponíveis da frota para escolher.
    $this->get(route('operation.sales.index', ['_modal' => 'create', 'warehouse_id' => $sale->warehouse_id, 'product_ids' => [$product->id]]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where("createFormProps.stockPositions.{$product->id}.fleet_assets.0.id", $asset->id));
});

test('QA2-FIN-001: aprovação repetida com instância desatualizada não duplica títulos', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-DUP', 20, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55, 'total' => 55]]]);

    withTenant(function () use ($sale) {
        $first = CommercialDocument::query()->findOrFail($sale->id);
        $second = CommercialDocument::query()->findOrFail($sale->id);
        $service = app(CommercialDocumentStatusService::class);

        $service->transition($first, 'approved');
        $service->transition($second, 'approved');

        expect(FinancialTitle::query()->where('commercial_document_id', $sale->id)->count())->toBe(1);
    });
});

test('QA2-FIN-002: "Cancelada" pelo seletor passa pelo cancelamento (títulos, reserva e bloqueio por baixa)', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-CANC', 20, qa5Warehouse()));

    $open = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 50, 'total' => 100]]]);
    $this->post(route('operation.sales.transition', $open), ['status' => 'approved'])->assertSessionHasNoErrors();
    // QA2-COM-055: cancelar pelo seletor também exige o motivo.
    $this->post(route('operation.sales.transition', $open), ['status' => 'cancelled', 'reason' => 'QA5 seletor'])->assertSessionHasNoErrors();

    withTenant(function () use ($open, $product) {
        expect(qa5Status($open))->toBe('cancelled')
            ->and(FinancialTitle::query()->where('commercial_document_id', $open->id)->where('status', '!=', 'cancelled')->count())->toBe(0)
            ->and((float) StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $open->warehouse_id)->value('reserved_quantity'))->toEqual(0.0);
    });

    $paid = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $this->post(route('operation.sales.transition', $paid), ['status' => 'approved'])->assertSessionHasNoErrors();
    withTenant(fn () => FinancialTitle::query()->where('commercial_document_id', $paid->id)->update(['status' => 'paid', 'paid_amount' => 10]));

    $this->post(route('operation.sales.transition', $paid), ['status' => 'cancelled', 'reason' => 'QA5 seletor'])->assertSessionHasErrors('status');

    expect(withTenant(fn () => qa5Status($paid)))->toBe('approved');
});

test('QA2-FIN-003: venda aprovada com falta lança o financeiro e a mensagem diz o que fica pendente', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-FALTA', 1, qa5Warehouse()));
    $existingSaleIds = withTenant(fn () => CommercialDocument::query()->withTrashed()->where('type', 'sale')->pluck('id')->all());

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => withTenant(fn () => qa5Warehouse()->id),
        'branch_id' => withTenant(fn () => qa5Warehouse()->branch_id),
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 10, 'total' => 30]],
    ])->assertSessionHas('success', fn (string $message) => str_contains($message, 'a NF-e e a baixa do estoque ficam pendentes até a cobertura (o financeiro é lançado na aprovação)'));

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existingSaleIds)->sole());
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    expect(withTenant(fn () => FinancialTitle::query()->where('commercial_document_id', $sale->id)->count()))->toBe(1);
});

test('QA2-FIN-004: reabrir venda exige a permissão de aprovar (mapa de rotas e operador sem aprovar recebe 403)', function () {
    $map = require app_path('Authorization/generated/route_permissions.php');

    expect($map['operation.sales.reopen'])->toBe('commercial.sales.approve')
        ->and($map['operation.sales.transition'])->toBe('commercial.sales.approve')
        ->and($map['operation.sales.bill'])->toBe('commercial.sales.invoice')
        ->and($map['operation.sales.emit-nfe'])->toBe('commercial.sales.invoice');

    actingAsTenantUser();
    $product = withTenant(fn () => qa5Product('QA5-PERM', 20, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    $operator = User::query()->where('email', 'operador@gestaohub.test')->firstOrFail();
    actingAsTenantUser($operator);

    if ($operator->can('commercial.sales.approve')) {
        $this->markTestSkipped('O operador do seed tem permissão de aprovar venda.');
    }

    $this->post(route('operation.sales.reopen', $sale))->assertForbidden();
    expect(withTenant(fn () => qa5Status($sale)))->toBe('approved');
});

test('QA2-COM-032: desconto maior que o subtotal é recusado; total nunca negativo', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-DESC', 20, qa5Warehouse()));
    $payload = [
        'branch_id' => withTenant(fn () => qa5Warehouse()->branch_id),
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'discount' => 400,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 349.99, 'commercial_intent' => 'sale']],
    ];

    $this->post(route('commercial.quotations.store'), $payload)
        ->assertSessionHasErrors(['discount' => 'O desconto (R$ 400,00) não pode ser maior que o subtotal dos itens (R$ 349,99).']);

    $this->post(route('operation.sales.store'), array_merge($payload, ['warehouse_id' => withTenant(fn () => qa5Warehouse()->id)]))
        ->assertSessionHasErrors('discount');
});

test('QA2-COM-037: validade anterior à emissão é recusada e orçamento vencido avisa na conversão', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-VAL', 20, qa5Warehouse()));

    $this->post(route('commercial.quotations.store'), [
        'branch_id' => withTenant(fn () => qa5Warehouse()->branch_id),
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'issue_date' => now()->toDateString(),
        'valid_until' => now()->subDays(12)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'commercial_intent' => 'sale']],
    ])->assertSessionHasErrors(['valid_until' => 'A validade não pode ser anterior à data de emissão.']);

    withTenant(function () use ($product) {
        $expired = qa5Quotation([
            ['product_id' => $product->id, 'description' => 'x', 'quantity' => 1, 'unit_price' => 10, 'total' => 10, 'commercial_intent' => 'sale'],
        ], ['issue_date' => now()->subDays(20)->toDateString(), 'valid_until' => now()->subDays(5)->toDateString()]);

        expect(QuotationItemClassifier::preview($expired)['expiry_warning'])
            ->toBe('Este orçamento venceu em '.now()->subDays(5)->format('d/m/Y').'. Confira preços e condições com o cliente antes de converter.');
    });
});

test('QA2-COM-040: proposta vencida não é convertida sem renovar a validade (RN-COM-07)', function () {
    actingAsTenantUser();

    $proposal = withTenant(function () {
        $proposal = CommercialDocument::query()->create([
            'type' => 'proposal', 'status' => 'draft', 'number' => 'PRO-QA5', 'total' => 55,
            'issue_date' => now()->subDays(10)->toDateString(), 'valid_until' => now()->subDays(3)->toDateString(),
        ]);
        $proposal->parties()->create(['partner_id' => qa5Client()->id, 'role' => 'customer']);

        return $proposal;
    });

    $this->post(route('commercial.documents.convert', $proposal), ['target_type' => 'quotation'])
        ->assertSessionHasErrors(['convert' => 'A proposta PRO-QA5 venceu em '.now()->subDays(3)->format('d/m/Y').'. Renove a validade antes de converter.']);

    $this->postJson(route('commercial.documents.convert', $proposal), ['target_type' => 'quotation'])->assertUnprocessable();

    withTenant(fn () => expect(CommercialDocument::query()->where('parent_id', $proposal->id)->exists())->toBeFalse()
        ->and(qa5Status($proposal))->toBe('draft'));
});

test('QA2-COM-031: parceiro inativo fica fora do autocomplete de documento novo e é recusado; documento existente segue editável', function () {
    $user = actingAsTenantUser();

    [$inactive, $product, $warehouse] = withTenant(function () {
        $inactive = Partner::query()->create(['name' => 'Cliente Inativo QA5', 'type' => 'pj', 'is_client' => true, 'status' => 'inactive']);

        return [$inactive, qa5Product('QA5-INAT', 20, qa5Warehouse()), qa5Warehouse()];
    });

    $this->get(route('commercial.quotations.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('modalProps.partners', fn ($partners) => collect($partners)->isNotEmpty() && collect($partners)->doesntContain('id', $inactive->id)));

    $items = [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'commercial_intent' => 'sale']];
    $message = 'O parceiro "Cliente Inativo QA5" está inativo e não pode receber documento novo. Reative o cadastro ou escolha outro parceiro.';

    $this->post(route('commercial.quotations.store'), ['branch_id' => $warehouse->branch_id, 'partner_id' => $inactive->id, 'items' => $items])
        ->assertSessionHasErrors(['partner_id' => $message]);
    $this->post(route('operation.sales.store'), ['warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $inactive->id, 'items' => $items])
        ->assertSessionHasErrors(['partner_id' => $message]);

    Passport::actingAs($user);
    $this->postJson('/api/v1/commercial-documents', [
        'type' => 'quotation', 'partner_id' => $inactive->id, 'branch_id' => $warehouse->branch_id, 'items' => $items,
    ])->assertUnprocessable()->assertJsonValidationErrors(['partner_id' => $message]);

    $existing = withTenant(function () use ($inactive, $product) {
        $quotation = qa5Quotation([
            ['product_id' => $product->id, 'description' => 'x', 'quantity' => 1, 'unit_price' => 10, 'total' => 10, 'commercial_intent' => 'sale'],
        ], [], $inactive);

        return $quotation;
    });

    $this->get(route('commercial.quotations.index', ['_modal' => 'edit-quotation', '_record' => $existing->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('modalProps.partners', fn ($partners) => collect($partners)
            ->contains(fn ($partner) => $partner['id'] === $inactive->id && $partner['name'] === 'Cliente Inativo QA5 (inativo)')));

    $this->put(route('commercial.quotations.update', $existing), [
        'branch_id' => $warehouse->branch_id, 'partner_id' => $inactive->id, 'issue_date' => now()->toDateString(), 'items' => $items,
    ])->assertSessionHasNoErrors();
});

test('QA2-COM-045: transição de venda proibida responde 422 com mensagem, não 500', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-TRANS', 20, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);

    $this->postJson(route('operation.sales.transition', $sale), ['status' => 'draft_unknown'])->assertUnprocessable();

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->postJson(route('operation.sales.transition', $sale), ['status' => 'draft'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

test('QA2-COM-046: Pré-NF-e com cadastro fiscal incompleto devolve página formatada que desliga a impressão', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-NCM', 20, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);

    $response = $this->get(route('operation.sales.nfe.danfe', ['commercialDocument' => $sale->id, 'embed' => 1]));

    $response->assertStatus(422);
    expect($response->headers->get('content-type'))->toContain('text/html')
        ->and($response->getContent())->toContain('data-print-unavailable="1"')
        ->and($response->getContent())->toContain('Pré-NF-e indisponível');
});

test('QA2-COM-047: venda convertida reserva estoque e a reaberta e aprovada de novo continua reservada', function () {
    actingAsTenantUser();

    [$quotation, $product, $warehouse] = withTenant(function () {
        $warehouse = qa5Warehouse();
        $product = qa5Product('QA5-RES', 10, $warehouse);
        $quotation = qa5Quotation([
            ['product_id' => $product->id, 'description' => 'x', 'quantity' => 3, 'unit_price' => 10, 'total' => 30, 'commercial_intent' => 'sale'],
        ], ['warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id]);

        return [$quotation, $product, $warehouse];
    });

    $this->post(route('commercial.documents.convert', $quotation), ['payment_method_id' => withTenant(fn () => qa5PaymentMethod()->id)])
        ->assertSessionHasNoErrors();

    $reserved = fn () => withTenant(fn () => (float) StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('reserved_quantity'));
    $sale = withTenant(fn () => CommercialDocument::query()->where('parent_id', $quotation->id)->where('type', 'sale')->firstOrFail());

    expect($reserved())->toEqual(3.0)
        ->and(withTenant(fn () => (float) $sale->fresh('items')->items->first()->reserved_quantity))->toEqual(3.0);

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->post(route('operation.sales.reopen', $sale))->assertSessionHas('success');
    expect($reserved())->toEqual(3.0);

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    expect($reserved())->toEqual(3.0);
});

test('QA2-COM-048: baixa da NF-e consome todas as linhas do mesmo produto', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-2LIN', 10, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [
        ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 10, 'total' => 20],
        ['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 10, 'total' => 30],
    ]]);

    withTenant(function () use ($sale, $product) {
        app(SaleStockReservationService::class)->fulfill($sale->fresh(['items.product']));
        $balance = StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $sale->warehouse_id)->first();

        expect((float) StockMovement::query()->where('reference_id', $sale->id)->where('product_id', $product->id)->sum('quantity'))->toEqual(-5.0)
            ->and((float) $balance->quantity)->toEqual(5.0)
            ->and((float) $balance->reserved_quantity)->toEqual(0.0);

        // Idempotente: uma segunda transmissão não baixa de novo.
        app(SaleStockReservationService::class)->fulfill($sale->fresh(['items.product']));
        expect((float) $balance->fresh()->quantity)->toEqual(5.0);
    });
});

test('QA2-COM-049: reabrir venda com emissão rejeitada estorna a saída de estoque e volta a reservar', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-REJ', 10, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 10, 'total' => 40]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    // A transmissão baixa o estoque (fulfill) e a SEFAZ rejeita a nota: a venda segue aprovada, sem NF-e autorizada.
    withTenant(fn () => app(SaleStockReservationService::class)->fulfill($sale->fresh(['items.product'])));

    $this->post(route('operation.sales.reopen', $sale))->assertSessionHas('success');

    withTenant(function () use ($sale, $product) {
        $balance = StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $sale->warehouse_id)->first();

        expect((float) StockMovement::query()->where('reference_id', $sale->id)->where('product_id', $product->id)->sum('quantity'))->toEqual(0.0)
            ->and((float) $balance->quantity)->toEqual(10.0)
            ->and((float) $balance->reserved_quantity)->toEqual(4.0);
    });
});

test('QA2-COM-029: vistoria mostra o retorno vinculado com rótulo legível e a aprovação grava a data', function () {
    actingAsTenantUser();

    [$inspection, $rental] = withTenant(function () {
        $warehouse = qa5Warehouse();
        $product = qa5Product('QA5-VIS', 5, $warehouse);
        $rental = CommercialDocument::query()->create([
            'type' => 'rental', 'status' => 'completed', 'number' => 'LOC-QA5V', 'total' => 10, 'warehouse_id' => $warehouse->id,
        ]);
        $return = ReturnEntry::query()->create([
            'origin_document_id' => $rental->id, 'status' => 'in_inspection', 'warehouse_id' => $warehouse->id, 'number' => 'DEV-QA5',
            'occurred_at' => now(),
        ]);
        CommercialDocumentItem::query()->create(['commercial_document_id' => $return->id, 'product_id' => $product->id, 'quantity' => 1, 'condition' => 'damaged']);

        return [Inspection::query()->create(['predecessor_id' => $return->id, 'status' => 'pending']), $rental];
    });

    $this->get(route('operation.inspections.index', ['_modal' => 'edit', '_record' => $inspection->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.record.return_id', $inspection->predecessor_id)
            ->where('modalProps.returns', fn ($returns) => collect($returns)->contains(
                fn ($option) => $option['id'] === $inspection->predecessor_id && str_starts_with($option['label'], 'LOC-QA5V · '),
            )));

    withTenant(function () use ($inspection) {
        app(InspectionService::class)->complete($inspection->fresh(), 'approved');

        expect($inspection->fresh()->occurred_at)->not->toBeNull();
    });
});

test('QA2-COM-038: negociação e proposta abrem painel próprio, não o de locação', function () {
    actingAsTenantUser();

    $negotiation = withTenant(function () {
        $doc = CommercialDocument::query()->create(['type' => 'negotiation', 'status' => 'draft', 'number' => 'NEG-QA5', 'total' => 0]);
        $doc->parties()->create(['partner_id' => qa5Client()->id, 'role' => 'customer']);

        return $doc;
    });

    $this->get(route('commercial.negotiations.index', ['_modal' => 'show', '_record' => $negotiation->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.document.id', $negotiation->id)
            ->where('modalProps.typeLabel', 'Negociação')
            ->missing('modalProps.rental')
            ->missing('modalProps.transitions'));
});

test('QA2-X-011: API v1 cita "motivo do cancelamento" e não "reason"', function () {
    $user = actingAsTenantUser();
    Passport::actingAs($user);

    $rental = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental', 'status' => 'approved', 'number' => 'LOC-QA5X', 'total' => 10,
        'start_date' => now()->toDateString(), 'end_date' => now()->addDays(5)->toDateString(),
    ]));

    $this->deleteJson("/api/v1/commercial-documents/{$rental->id}", ['reason' => 'ab'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason' => 'Descreva o motivo do cancelamento com pelo menos 3 caracteres.']);
});

test('QA2-X-012: unidade inteira recusa quantidade fracionada; unidade fracionável aceita', function () {
    actingAsTenantUser();

    [$integer, $fractional] = withTenant(fn () => [
        qa5Product('QA5-UN', 20, qa5Warehouse()),
        qa5Product('QA5-M', 20, qa5Warehouse(), ['unit' => 'M']),
    ]);

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => withTenant(fn () => qa5Warehouse()->id),
        'branch_id' => withTenant(fn () => qa5Warehouse()->branch_id),
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'items' => [
            ['product_id' => $fractional->id, 'quantity' => 2.5, 'unit_price' => 10],
            ['product_id' => $integer->id, 'quantity' => 0.5, 'unit_price' => 10],
        ],
    ])->assertSessionHasErrors(['items.1.quantity' => "A unidade UN de \"{$integer->name}\" aceita só quantidade inteira."])
        ->assertSessionDoesntHaveErrors('items.0.quantity');
});

test('QA2-X-013: export de orçamentos traz o rótulo da situação, não a chave', function () {
    actingAsTenantUser();

    withTenant(fn () => qa5Quotation([], ['number' => 'ORC-QA5-EXP', 'status' => 'draft']));

    $response = $this->get(route('commercial.quotations.export', ['format' => 'csv', 'columns' => ['number', 'status'], 'search' => 'ORC-QA5-EXP']));
    $response->assertOk();
    $content = $response->streamedContent();

    expect($content)->toContain('ORC-QA5-EXP;"Em aberto"')
        ->and($content)->not->toContain('ORC-QA5-EXP;draft');
});

test('QA2-X-014: reabrir com título baixado fala de reabrir; flash da proposta chega na lista de propostas', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa5Product('QA5-COPY', 20, qa5Warehouse()));
    $sale = qa5StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();
    withTenant(fn () => FinancialTitle::query()->where('commercial_document_id', $sale->id)->update(['status' => 'paid', 'paid_amount' => 10]));

    $this->post(route('operation.sales.reopen', $sale))
        ->assertSessionHas('error', 'Não é possível reabrir: há títulos recebidos ou baixados. Estorne as baixas antes de reabrir o pedido.');

    $this->post(route('commercial.proposals.store'), [
        'partner_id' => withTenant(fn () => qa5Client()->id),
        'branch_id' => withTenant(fn () => qa5Warehouse()->branch_id),
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ])->assertRedirect(route('commercial.proposals.index'))->assertSessionHas('success');
});
