<?php

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Financial\SettlementService;
use App\Services\Stock\StockLedger;
use App\Support\Commercial\QuotationConversionContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa6Warehouse(): Warehouse
{
    return Warehouse::query()->where('active', true)->whereNotNull('branch_id')->orderBy('name')->firstOrFail();
}

function qa6Client(): Partner
{
    return Partner::query()
        ->where('is_client', true)
        ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))
        ->firstOrFail();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qa6Product(string $sku, float $stock = 0, ?Warehouse $warehouse = null, array $attributes = []): Product
{
    $product = Product::query()->create(array_merge([
        'name' => 'Produto QA6 '.$sku,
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
 * Produto seriado com frota de locação e `count` bens disponíveis no depósito.
 *
 * @return array{0: Product, 1: list<Asset>}
 */
function qa6Fleet(Warehouse $warehouse, int $count): array
{
    $product = qa6Product('QA6-GEN', 0, $warehouse, ['control_mode' => ControlMode::Serialized, 'sale_price' => 900]);
    $assets = [];

    for ($index = 1; $index <= $count; $index++) {
        $assets[] = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => "QA6-GEN-SN-{$index}-".Str::random(4),
            'asset_tag' => "QA6-PAT-{$index}-".Str::random(4),
            'status' => AssetStatus::Available->value,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
        ]);
    }

    return [$product, $assets];
}

/**
 * Locação aprovada e futura (28 a 35 dias à frente) com o compromisso do produto no depósito.
 *
 * @param  array<string, mixed>  $commitment
 */
function qa6FutureRental(Product $product, Warehouse $warehouse, float $quantity, array $commitment = []): CommercialDocument
{
    $rental = CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => 'approved',
        'total' => 100,
        'number' => 'LOC-QA6-'.Str::upper(Str::random(4)),
        'branch_id' => $warehouse->branch_id,
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->addDays(28)->toDateString(),
        'end_date' => now()->addDays(35)->toDateString(),
    ]);

    OperationalCommitment::query()->create(array_merge([
        'commercial_document_id' => $rental->id,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'commitment_type' => CommitmentType::Rental,
        'availability_type' => AvailabilityType::Rented,
        'status' => 'active',
        'quantity' => $quantity,
        'start_date' => $rental->start_date?->toDateString(),
        'end_date' => $rental->end_date?->toDateString(),
    ], $commitment));

    return $rental;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function qa6StoreSale(array $overrides): CommercialDocument
{
    $warehouse = withTenant(fn () => qa6Warehouse());
    $client = withTenant(fn () => qa6Client());

    $existing = withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->pluck('id')->all());

    test()->post(route('operation.sales.store'), array_merge([
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $client->id,
    ], $overrides))->assertSessionHasNoErrors()->assertRedirect();

    return withTenant(fn () => CommercialDocument::query()->where('type', 'sale')->whereNotIn('id', $existing)->firstOrFail());
}

function qa6Status(mixed $model): string
{
    $fresh = $model->fresh();

    return (string) ($fresh->status?->value ?? $fresh->status);
}

test('QA2-COM-031: lookup de cliente com active_only (documento novo) tira o inativo; sem o parâmetro (filtros) mantém', function () {
    actingAsTenantUser();

    withTenant(fn () => Partner::query()->create(['name' => 'Horizonte Inativa Teste', 'type' => 'pj', 'is_client' => true, 'status' => 'inactive']));

    $labels = fn (array $params) => collect($this->getJson(route('api.lookup.search', ['entity' => 'clients', ...$params]))
        ->assertOk()
        ->json())->pluck('label')->all();

    expect($labels(['q' => 'Horizonte Inativa Teste', 'active_only' => 1]))->toBe([])
        ->and($labels(['q' => 'Horizonte Inativa Teste']))->toBe(['Horizonte Inativa Teste'])
        ->and(collect($this->getJson(route('api.lookup.search', ['entity' => 'partners', 'q' => 'Horizonte Inativa Teste', 'active_only' => 1]))->json()))->toBeEmpty();
});

test('QA2-COM-032: o Editar do orçamento devolve o erro do desconto no campo discount', function () {
    actingAsTenantUser();

    [$quotation, $product, $warehouse] = withTenant(function () {
        $warehouse = qa6Warehouse();
        $product = qa6Product('QA6-DESC', 10, $warehouse, ['sale_price' => 99.99]);
        $quotation = CommercialDocument::query()->create([
            'type' => 'quotation', 'status' => 'draft', 'number' => 'ORC-QA6-'.Str::random(4),
            'branch_id' => $warehouse->branch_id, 'issue_date' => now()->toDateString(), 'subtotal' => 99.99, 'total' => 99.99,
        ]);
        $quotation->parties()->create(['partner_id' => qa6Client()->id, 'role' => 'customer']);

        return [$quotation, $product, $warehouse];
    });

    $this->put(route('commercial.quotations.update', $quotation), [
        'branch_id' => $warehouse->branch_id,
        'partner_id' => withTenant(fn () => qa6Client()->id),
        'issue_date' => now()->toDateString(),
        'discount' => 400,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 99.99, 'commercial_intent' => 'sale']],
    ])->assertSessionHasErrors(['discount' => 'O desconto (R$ 400,00) não pode ser maior que o subtotal dos itens (R$ 99,99).']);
});

test('QA2-COM-050: Converter sugere o depósito padrão da filial do orçamento e lista só os depósitos dela', function () {
    actingAsTenantUser();

    [$quotation, $defaultWarehouseId, $branchWarehouseIds] = withTenant(function () {
        $branch = Branch::query()->where('is_main', true)->first() ?? Branch::query()->firstOrFail();
        $otherBranch = Branch::query()->whereKeyNot($branch->id)->first()
            ?? Branch::query()->create(['name' => 'Filial QA6', 'active' => true]);
        // Depósito de outra filial que viria primeiro na ordem alfabética.
        Warehouse::query()->create(['name' => 'AAA Depósito QA6 outra filial', 'code' => 'QA6-AAA', 'branch_id' => $otherBranch->id, 'active' => true]);
        Warehouse::query()->firstOrCreate(
            ['code' => 'QA6-MAIN'],
            ['name' => 'Depósito QA6 da filial', 'branch_id' => $branch->id, 'active' => true],
        );

        $quotation = CommercialDocument::query()->create([
            'type' => 'quotation', 'status' => 'draft', 'number' => 'ORC-QA6-'.Str::random(4),
            'branch_id' => $branch->id, 'warehouse_id' => null, 'issue_date' => now()->toDateString(), 'total' => 10,
        ]);
        $quotation->parties()->create(['partner_id' => qa6Client()->id, 'role' => 'customer']);

        return [
            $quotation,
            Warehouse::defaultIdForBranch($branch->id),
            Warehouse::query()->where('branch_id', $branch->id)->where('active', true)->pluck('id')->sort()->values()->all(),
        ];
    });

    $this->get(route('commercial.quotations.index', ['_modal' => 'convert-quotation', '_record' => $quotation->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.defaultWarehouseId', $defaultWarehouseId)
            ->where('modalProps.warehouses', fn ($warehouses) => collect($warehouses)->pluck('id')->sort()->values()->all() === $branchWarehouseIds));

    $context = withTenant(fn () => QuotationConversionContext::fromDocument($quotation->fresh()));

    expect($context['warehouse_id'])->toBe($defaultWarehouseId);
});

test('QA2-COM-051: venda de bem da frota recusa quando a locação futura ficaria sem bem (tela, seletor e API)', function () {
    $user = actingAsTenantUser();

    [$product, $assets, $warehouse] = withTenant(function () {
        $warehouse = qa6Warehouse();
        [$product, $assets] = qa6Fleet($warehouse, 2);

        return [$product, $assets, $warehouse];
    });

    // Rascunho gravado antes da locação futura: a aprovação pelo seletor confere de novo.
    $draftSale = qa6StoreSale(['items' => [['product_id' => $product->id, 'asset_id' => $assets[0]->id, 'quantity' => 1, 'unit_price' => 900]]]);
    $rental = withTenant(fn () => qa6FutureRental($product, $warehouse, 2));

    $period = now()->addDays(28)->format('d/m').' a '.now()->addDays(35)->format('d/m');
    $expected = "Bem comprometido com a locação {$rental->number} de {$period} (saldo livre no período: 0). A venda deixaria a locação sem equipamento: escolha outro bem ou depósito, ou ajuste a locação antes de vender.";
    $item = ['product_id' => $product->id, 'asset_id' => $assets[0]->id, 'quantity' => 1, 'unit_price' => 900];
    $client = withTenant(fn () => qa6Client());

    // Tela: registrar a venda.
    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $client->id, 'items' => [$item],
    ])->assertSessionHasErrors(['items.0.asset_id' => $expected]); // QA2-X-024: a recusa vai para o seletor do bem da linha.

    // API v1: 422 com a mesma mensagem, nada gravado.
    Passport::actingAs($user);
    $this->postJson('/api/v1/commercial-documents', [
        'type' => 'sale', 'partner_id' => $client->id, 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'items' => [$item],
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.asset_id' => $expected]);

    expect(withTenant(fn () => qa6Status($assets[0])))->toBe('available');

    // Seletor de situação: o rascunho aprovado depois da locação é recusado e o bem segue disponível.
    $this->post(route('operation.sales.transition', $draftSale), ['status' => 'approved'])
        ->assertSessionHasErrors(['status' => $expected]);
    expect(withTenant(fn () => qa6Status($assets[0])))->toBe('available');

    // Bem reservado para a locação (compromisso com o próprio bem): mensagem sem saldo.
    withTenant(fn () => qa6FutureRental($product, $warehouse, 1, ['asset_id' => $assets[1]->id]));
    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'partner_id' => $client->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $assets[1]->id, 'quantity' => 1, 'unit_price' => 900]],
    ])->assertSessionHasErrors('items.0.asset_id');
    expect(session('errors')->first('items.0.asset_id'))->toStartWith('Bem comprometido com a locação LOC-QA6-');
});

test('QA2-COM-051: com saldo no período a venda do bem segue normal', function () {
    actingAsTenantUser();

    [$product, $assets] = withTenant(function () {
        $warehouse = qa6Warehouse();
        [$product, $assets] = qa6Fleet($warehouse, 3);
        qa6FutureRental($product, $warehouse, 2);

        return [$product, $assets];
    });

    $sale = qa6StoreSale(['items' => [['product_id' => $product->id, 'asset_id' => $assets[0]->id, 'quantity' => 1, 'unit_price' => 900]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    expect(withTenant(fn () => qa6Status($assets[0])))->toBe('sold');
});

test('QA2-FIN-006: baixa de título de venda é estornada com motivo e a venda pode ser cancelada depois', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa6Product('QA6-FIN', 20, qa6Warehouse()));
    $sale = qa6StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 62.98, 'total' => 62.98]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    [$title, $settlement] = withTenant(function () use ($sale) {
        $title = FinancialTitle::query()->where('commercial_document_id', $sale->id)->firstOrFail();
        $settlement = app(SettlementService::class)->settle($title, ['amount' => 62.98, 'settled_at' => now()->toDateString()]);

        return [$title, $settlement];
    });

    $this->post(route('commercial.documents.cancel', $sale), ['reason' => 'QA6'])->assertSessionHasErrors();

    // Sem motivo: recusa no campo.
    $this->post(route('financial.settlements.reverse', $settlement), [])->assertSessionHasErrors('reason');

    $this->post(route('financial.settlements.reverse', $settlement), ['reason' => 'Boleto devolvido'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Baixa estornada.');

    withTenant(function () use ($title, $settlement) {
        expect(qa6Status($title))->toBe('open')
            ->and((float) $title->fresh()->paid_amount)->toEqual(0.0)
            ->and($settlement->fresh()->reversal?->reason)->toBe('Boleto devolvido')
            ->and(FinancialSettlement::query()->whereKey($settlement->id)->exists())->toBeTrue();
    });

    $this->post(route('commercial.documents.cancel', $sale), ['reason' => 'Cliente desistiu'])->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa6Status($sale)))->toBe('cancelled')
        ->and(withTenant(fn () => qa6Status($title)))->toBe('cancelled');

    // Estornar de novo: a recusa vem como aviso (flash) e no campo.
    $this->post(route('financial.settlements.reverse', $settlement), ['reason' => 'de novo'])
        ->assertSessionHas('error', 'Baixa já foi estornada.')
        ->assertSessionHasErrors(['reverse' => 'Baixa já foi estornada.']);
});

test('QA2-FIN-006: estorno da baixa de venda já cancelada deixa o título cancelado', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa6Product('QA6-FIN2', 20, qa6Warehouse()));
    $sale = qa6StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    [$title, $settlement] = withTenant(function () use ($sale) {
        $title = FinancialTitle::query()->where('commercial_document_id', $sale->id)->firstOrFail();
        $settlement = app(SettlementService::class)->settle($title, ['amount' => 10, 'settled_at' => now()->toDateString()]);
        // Venda cancelada antes da regra "estorne as baixas antes" (VEN-38 do QA).
        CommercialDocument::query()->whereKey($sale->id)->update(['status' => 'cancelled']);

        return [$title, $settlement];
    });

    $this->post(route('financial.settlements.reverse', $settlement), ['reason' => 'QA2 limpeza: venda cancelada'])->assertSessionHasNoErrors();

    expect(withTenant(fn () => qa6Status($title)))->toBe('cancelled');
});

test('QA2-COM-054: cancelamento em lote de vendas exige motivo e o grava; orçamentos seguem sem motivo', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qa6Product('QA6-LOTE', 20, qa6Warehouse()));
    $first = qa6StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);
    $second = qa6StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => [$first->id, $second->id]])
        ->assertSessionHasErrors(['reason' => 'Informe o motivo do cancelamento.']);
    expect(withTenant(fn () => qa6Status($first)))->toBe('draft');

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => [$first->id, $second->id], 'reason' => 'Lançadas em duplicidade'])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($first, $second) {
        expect(qa6Status($first))->toBe('cancelled')->and(qa6Status($second))->toBe('cancelled')
            ->and(Activity::query()->where('subject_id', $first->id)->where('description', 'Registro cancelado: Lançadas em duplicidade')->exists())->toBeTrue();
    });

    $quotation = withTenant(function () {
        $quotation = CommercialDocument::query()->create([
            'type' => 'quotation', 'status' => 'draft', 'number' => 'ORC-QA6-'.Str::random(4), 'issue_date' => now()->toDateString(), 'total' => 10,
        ]);
        $quotation->parties()->create(['partner_id' => qa6Client()->id, 'role' => 'customer']);

        return $quotation;
    });

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => [$quotation->id]])->assertSessionHasNoErrors();
    expect(withTenant(fn () => qa6Status($quotation)))->toBe('cancelled');
});

test('QA2-COM-052: venda em filial sem depósito explica que falta cadastrar o depósito da filial', function () {
    actingAsTenantUser();

    [$branch, $product] = withTenant(fn () => [
        Branch::query()->create(['name' => 'Filial sem depósito QA6', 'active' => true]),
        qa6Product('QA6-SEMDEP', 20, qa6Warehouse()),
    ]);

    $this->post(route('operation.sales.store'), [
        'branch_id' => $branch->id,
        'partner_id' => withTenant(fn () => qa6Client()->id),
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ])->assertSessionHasErrors([
        'items' => 'A filial da venda não tem depósito: cadastre um depósito para ela (Cadastros > Filiais > Depósitos) ou escolha outra filial.',
    ]);
});

test('QA2-COM-053: Editar do bem não muda a situação; "Desfazer venda" devolve o bem com motivo e entrada de estorno', function () {
    actingAsTenantUser();

    [$product, $assets] = withTenant(function () {
        [$product, $assets] = qa6Fleet(qa6Warehouse(), 2);
        // Bem vendido pelo código antigo: `sold` sem venda com `asset_id`, mas com a saída da venda na trilha
        // (QA2-COM-059: o "Desfazer venda" só estorna uma saída de venda que existiu).
        $oldSale = CommercialDocument::query()->create(['type' => 'sale', 'status' => 'cancelled', 'number' => 'VEN-QA6-OLD', 'total' => 900]);
        app(StockLedger::class)->recordAssetExit($assets[0], StockMovementType::Exit, $oldSale, 'Venda do bem da frota');
        $assets[0]->update(['status' => AssetStatus::Sold->value, 'sold_at' => now()]);

        return [$product, $assets];
    });

    $asset = $assets[0];
    $payload = withTenant(fn () => [
        'asset_type_id' => $asset->fresh()->asset_type_id ?? AssetType::query()->value('id'),
        'serial_number' => $asset->serial_number,
        'asset_tag' => $asset->asset_tag,
    ]);

    $this->put(route('products.assets.update', [$product, $asset]), [...$payload, 'status' => 'available'])
        ->assertSessionHasErrors(['status' => 'A situação do bem não muda pelo Editar: use as ações de situação do bem.']);
    expect(withTenant(fn () => qa6Status($asset)))->toBe('sold');

    $this->post(route('products.assets.reverse-sale', [$product, $asset]), [])->assertSessionHasErrors('reason');

    $this->post(route('products.assets.reverse-sale', [$product, $asset]), ['reason' => 'Vendido pelo código antigo'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    withTenant(function () use ($asset) {
        $movement = StockMovement::query()->where('asset_id', $asset->id)->latest()->firstOrFail();

        expect(qa6Status($asset))->toBe('available')
            ->and($asset->fresh()->sold_at)->toBeNull()
            ->and((float) $movement->quantity)->toEqual(1.0)
            ->and($movement->notes)->toContain('Vendido pelo código antigo');
    });

    // Bem vendido por venda aprovada: o caminho é a venda (reabrir/cancelar).
    $sale = qa6StoreSale(['items' => [['product_id' => $product->id, 'asset_id' => $assets[1]->id, 'quantity' => 1, 'unit_price' => 900]]]);
    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    $this->post(route('products.assets.reverse-sale', [$product, $assets[1]]), ['reason' => 'tentativa'])
        ->assertSessionHasErrors(['reason' => "O bem está na venda {$sale->number}, aprovada: para devolvê-lo à frota, reabra ou cancele a venda."]);
    expect(withTenant(fn () => qa6Status($assets[1])))->toBe('sold');
});

test('QA2-X-016: lista de Negociações rotula "completed" pelo status_definitions', function () {
    actingAsTenantUser();

    withTenant(function () {
        $negotiation = CommercialDocument::query()->create([
            'type' => 'negotiation', 'status' => 'completed', 'number' => 'NEG-QA6-'.Str::random(4), 'issue_date' => now()->toDateString(), 'total' => 0,
        ]);
        $negotiation->parties()->create(['partner_id' => qa6Client()->id, 'role' => 'customer']);
    });

    $expected = withTenant(fn () => StatusDefinition::query()
        ->where('entity_type', 'commercial_document')->where('key', 'completed')->value('label')) ?? 'Concluída';

    $this->get(route('commercial.negotiations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tqlSchema', fn ($schema) => str_contains(
            json_encode($schema, JSON_UNESCAPED_UNICODE),
            '{"id":"completed","name":"'.$expected.'"}',
        )));
});

test('QA2-X-017: Editar de orçamento e de venda traz as posições de estoque dos itens gravados', function () {
    actingAsTenantUser();

    [$quotation, $product] = withTenant(function () {
        $warehouse = qa6Warehouse();
        $product = qa6Product('QA6-EST', 77.5, $warehouse);
        $quotation = CommercialDocument::query()->create([
            'type' => 'quotation', 'status' => 'draft', 'number' => 'ORC-QA6-'.Str::random(4),
            'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'issue_date' => now()->toDateString(), 'total' => 10,
        ]);
        $quotation->parties()->create(['partner_id' => qa6Client()->id, 'role' => 'customer']);
        $quotation->items()->create(['product_id' => $product->id, 'description' => 'x', 'quantity' => 1, 'unit_price' => 10, 'total' => 10, 'commercial_intent' => 'sale']);

        return [$quotation, $product];
    });

    $this->get(route('commercial.quotations.index', ['_modal' => 'edit-quotation', '_record' => $quotation->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has("modalProps.stockPositions.{$product->id}"));

    $sale = qa6StoreSale(['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10]]]);

    $this->get(route('operation.sales.index', ['_modal' => 'edit-sale', '_record' => $sale->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has("modalProps.stockPositions.{$product->id}"));
});
