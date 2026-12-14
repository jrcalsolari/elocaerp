<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityCalendarService;
use App\Services\Commercial\AvailabilityInventory;
use App\Services\Commercial\AvailabilityMatrixService;
use App\Services\Commercial\AvailabilityService;
use App\Services\CustomField\CustomFieldService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('disponibilidade lista produtos em grade com datas', function () {
    actingAsTenantUser();

    $response = $this->get(route('availability.index', [
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(6)->toDateString(),
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Commercial/Availability/Index')
        ->where('view', 'list')
        ->where('filters.tql', '')
        ->has('tqlSchema')
        ->has('fieldLabels')
        ->has('matrix.dates', 7)
        ->has('matrix.rows')
        ->has('warehouses')
        ->missing('products')
        ->missing('calendar')
    );
});

test('resumo da listagem conta o catálogo filtrado e não só a página', function () {
    actingAsTenantUser();

    $prefix = 'AVAIL-SUM-'.uniqid();

    withTenant(function () use ($prefix) {
        foreach (range(1, 6) as $index) {
            Product::query()->create([
                'name' => $prefix.' '.$index,
                'sku' => $prefix.'-'.$index,
                'control_mode' => ControlMode::QuantityUntracked,
                'tracks_stock' => false,
                'status' => 'active',
            ]);
        }
    });

    $response = $this->get(route('availability.index', [
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(6)->toDateString(),
        'search' => $prefix,
        'per_page' => 5,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('matrix.rows', fn ($rows) => count($rows) === 5)
        ->where('matrix.summary.products', 6)
        ->where('matrix.summary.untracked', 6)
    );
});

test('disponibilidade filtra produtos via TQL no SKU', function () {
    actingAsTenantUser();

    $sku = 'AVAIL-TQL-'.uniqid();

    withTenant(function () use ($sku) {
        Product::query()->create([
            'name' => 'Produto filtro TQL',
            'sku' => $sku,
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'status' => 'active',
        ]);
    });

    $tql = 'sku = "'.$sku.'"';

    $response = $this->get(route('availability.index', [
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(6)->toDateString(),
        'tql' => $tql,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.tql', $tql)
        ->where('matrix.rows', fn ($rows) => count($rows) === 1 && $rows[0]['sku'] === $sku)
    );
});

test('disponibilidade ignora TQL inválido sem quebrar a listagem', function () {
    actingAsTenantUser();

    $response = $this->get(route('availability.index', [
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(6)->toDateString(),
        'tql' => 'campo_inexistente_xyz = "x"',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.tql', 'campo_inexistente_xyz = "x"')
        ->has('matrix.rows')
        ->where('matrix.summary.products', fn ($count) => $count >= 1)
    );
});

test('calendário mostra o mês inteiro sem paginar produtos e preserva o período da locação', function () {
    actingAsTenantUser();

    $start = now()->toDateString();
    $end = now()->addDays(6)->toDateString();
    $month = now()->format('Y-m');
    $daysInMonth = now()->daysInMonth;

    $response = $this->get(route('availability.index', [
        'view' => 'calendar',
        'start_date' => $start,
        'end_date' => $end,
        'month' => $month,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Commercial/Availability/Index')
        ->where('view', 'calendar')
        ->where('filters.start_date', $start)
        ->where('filters.end_date', $end)
        ->where('filters.month', $month)
        ->where('filters.rent_start', null)
        ->where('filters.rent_end', null)
        ->missing('products')
        ->missing('calendar')
        ->has('matrix.dates', $daysInMonth)
        ->has('matrix.rows')
        ->has('matrix.paginator')
        ->where('matrix.paginator.current_page', 1)
        ->where('matrix.paginator.last_page', 1)
    );
});

test('período da locação desejado é independente do período consultado', function () {
    actingAsTenantUser();

    $consultedStart = now()->toDateString();
    $consultedEnd = now()->addDays(13)->toDateString();
    $rentStart = now()->addDays(2)->toDateString();
    $rentEnd = now()->addDays(5)->toDateString();

    $response = $this->get(route('availability.index', [
        'start_date' => $consultedStart,
        'end_date' => $consultedEnd,
        'rent_start' => $rentStart,
        'rent_end' => $rentEnd,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.start_date', $consultedStart)
        ->where('filters.end_date', $consultedEnd)
        ->where('filters.rent_start', $rentStart)
        ->where('filters.rent_end', $rentEnd)
        ->has('matrix.dates', 14)
    );
});

test('quantitativo com estoque: saldo, comprometido e disponível (CA-17)', function () {
    actingAsTenantUser();

    [$product, $start, $end] = withTenant(function () {
        $warehouse = Warehouse::query()->first();
        $product = Product::query()->firstOrCreate(
            ['sku' => 'CAD-AVAIL'],
            [
                'name' => 'Cadeira dobrável',
                'control_mode' => ControlMode::QuantityTracked,
                'tracks_stock' => true,
                'status' => 'active',
            ],
        );

        StockBalance::query()->firstOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 10, 'reserved_quantity' => 0],
        );

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'total' => 200,
        ]);

        $start = now()->toDateString();
        $end = now()->addDays(2)->toDateString();

        OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => 3,
            'status' => 'active',
        ]);

        return [$product, $start, $end];
    });

    $matrix = withTenant(fn () => app(AvailabilityMatrixService::class)->matrix(
        Request::create('/', 'GET', ['search' => 'Cadeira dobrável']),
        $start,
        $end,
        app(CustomFieldService::class),
    ));

    $row = collect($matrix['rows'])->firstWhere('id', $product->id);
    expect($row)->not->toBeNull();
    expect($row['stock'])->toBe(10);
    expect($row['tracks_stock'])->toBeTrue();
    expect($row['days'][0]['confirmed'])->toBe(0);
    expect($row['days'][0]['projected'])->toBe(3);
    // RN-DSP-02: "Disponível" considera só o confirmado; o projetado aparece separado.
    expect($row['days'][0]['available'])->toBe(10);
    expect($row['days'][0]['available_projected'])->toBe(7);
    expect($row['days'][0]['tone'])->toBe('projected');

    $check = withTenant(fn () => app(AvailabilityService::class)->check($product->id, $start, $end));
    expect($check['available'])->toBeTrue()
        ->and($check['stock'])->toBe(10)
        ->and($check['available_qty'])->toBe(7)
        ->and($check['projected'])->toBeTrue()
        ->and($check['confirmed'])->toBeFalse();
});

test('locação ativa quantitativa entra como comprometido confirmado (OP-014)', function () {
    actingAsTenantUser();

    [$product, $start, $end] = withTenant(function () {
        $warehouse = Warehouse::query()->first();
        $product = Product::query()->create([
            'name' => 'Andaime tubo e coupler (m²)',
            'sku' => 'AND-M2-OP014',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 61,
            'reserved_quantity' => 0,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'active',
            'number' => 'LOC-4-OP014',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'total' => 120,
        ]);

        $start = now()->toDateString();
        $end = now()->addDays(2)->toDateString();

        OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Rental,
            'availability_type' => AvailabilityType::Rented,
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => 8,
            'status' => 'active',
        ]);

        return [$product, $start, $end];
    });

    $matrix = withTenant(fn () => app(AvailabilityMatrixService::class)->matrix(
        Request::create('/', 'GET', ['search' => 'AND-M2-OP014']),
        $start,
        $end,
        app(CustomFieldService::class),
    ));

    $row = collect($matrix['rows'])->firstWhere('id', $product->id);
    expect($row)->not->toBeNull();
    expect($row['stock'])->toBe(61);
    expect($row['days'][0]['confirmed'])->toBe(8);
    expect($row['days'][0]['projected'])->toBe(0);
    expect($row['days'][0]['available'])->toBe(53);
    expect($row['days'][0]['confirmed'] + $row['days'][0]['projected'] + $row['days'][0]['at_risk'])->toBeGreaterThan(0);
});

test('item quantitativo de locação ativa ocupa a célula sem operational_commitment (OP-014)', function () {
    actingAsTenantUser();

    [$product, $start, $end] = withTenant(function () {
        $warehouse = Warehouse::query()->first();
        $product = Product::query()->create([
            'name' => 'Andaime sem compromisso explícito',
            'sku' => 'AND-M2-ITEM',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 61,
            'reserved_quantity' => 0,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'active',
            'number' => 'LOC-4-ITEM',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(14)->toDateString(),
            'total' => 96,
        ]);

        $document->items()->create([
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 12,
            'unit_price' => 8,
            'total' => 96,
        ]);

        expect($document->commitments()->count())->toBe(0);

        return [$product, now()->toDateString(), now()->addDays(2)->toDateString()];
    });

    $matrix = withTenant(fn () => app(AvailabilityMatrixService::class)->matrix(
        Request::create('/', 'GET', ['search' => 'AND-M2-ITEM']),
        $start,
        $end,
        app(CustomFieldService::class),
    ));

    $row = collect($matrix['rows'])->firstWhere('id', $product->id);
    expect($row)->not->toBeNull();
    expect($row['days'][0]['confirmed'])->toBe(12);
    expect($row['days'][0]['available'])->toBe(49);
    expect($row['days'][0]['confirmed'] + $row['days'][0]['projected'] + $row['days'][0]['at_risk'])->toBeGreaterThan(0);
});

test('produto sem estoque não exibe saldo fictício (CA-18, RN-DSP-03)', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->create([
        'name' => 'Taxa de montagem avulsa',
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'status' => 'active',
    ]));

    $matrix = withTenant(fn () => app(AvailabilityMatrixService::class)->matrix(
        Request::create('/', 'GET', ['search' => 'Taxa de montagem avulsa']),
        now()->toDateString(),
        now()->addDay()->toDateString(),
        app(CustomFieldService::class),
    ));

    $row = collect($matrix['rows'])->firstWhere('id', $product->id);
    expect($row)->not->toBeNull();
    expect($row['tracks_stock'])->toBeFalse();
    expect($row['stock'])->toBeNull();
    expect($row['days'][0]['available'])->toBeNull();
    expect($row['days'][0]['tone'])->toBe('untracked');
});

test('seriado confirma compromisso com bem e projeta sem bem (CA-19)', function () {
    actingAsTenantUser();

    [$product, $start] = withTenant(function () {
        $warehouse = Warehouse::query()->first();
        $product = Product::query()->create([
            'name' => 'Gerador 5 kVA',
            'sku' => 'GER-CA19',
            'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $asset = null;

        foreach (range(1, 5) as $index) {
            $created = Asset::query()->create([
                'product_id' => $product->id,
                'serial_number' => 'GER-CA19-00'.$index,
                'asset_tag' => 'PAT-CA19-'.$index,
                'status' => 'available',
                'warehouse_id' => $warehouse->id,
            ]);

            $asset ??= $created;
        }

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'total' => 350,
        ]);
        $start = now()->toDateString();

        OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Allocation,
            'availability_type' => AvailabilityType::Rented,
            'start_date' => $start,
            'end_date' => now()->addDays(1)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        return [$product, $start];
    });

    $calendar = withTenant(fn () => app(AvailabilityCalendarService::class)->calendar(
        $product->id,
        now()->format('Y-m'),
    ));

    $day = collect($calendar['days'])->firstWhere('date', $start);
    expect($calendar['product']['stock'])->toBe(5);
    expect($day['confirmed'])->toBe(1);
    expect($day['projected'])->toBe(0);
    expect($day['available'])->toBe(4);
    expect($day['tone'])->toBe('partial');
});

test('retorno atrasado marca dias futuros como em risco (CA-21, RN-DSP-06)', function () {
    actingAsTenantUser();

    [$product, $future] = withTenant(function () {
        $warehouse = Warehouse::query()->first();
        $product = Product::query()->create([
            'name' => 'Andaime em atraso',
            'sku' => 'AND-RISK',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        StockBalance::query()->create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        // Locação ativa = já enviada; só o que saiu e não voltou fica em risco (RN-DSP-06).
        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'active',
            'total' => 80,
        ]);

        OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Rental,
            'availability_type' => AvailabilityType::Rented,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'quantity' => 2,
            'status' => 'active',
        ]);

        return [$product, now()->addDay()->toDateString()];
    });

    $cell = withTenant(function () use ($product, $future) {
        $inventory = app(AvailabilityInventory::class);
        $snapshot = $inventory->stockSnapshot($product);
        $commitments = $inventory->commitmentsForProducts([$product->id], $future, $future);
        $dayCommitments = $commitments->filter(fn ($commitment) => $inventory->occupiesDate($commitment, $future));

        return $inventory->dayCell($snapshot, $dayCommitments, $future);
    });

    expect($cell['at_risk'])->toBe(2);
    expect($cell['tone'])->toBe('at_risk');
    expect($cell['available'])->toBe(5);
    expect($cell['available_worst'])->toBe(3);
});

test('endpoint json do calendário devolve estoque e disponível', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('sku', 'BET-400')->first());

    $response = $this->getJson(route('availability.calendar', [
        'product_id' => $product->id,
        'month' => now()->format('Y-m'),
    ]));

    $response->assertOk()
        ->assertJsonPath('product.id', $product->id)
        ->assertJsonPath('product.stock', 3)
        ->assertJsonStructure(['month', 'days', 'items']);
});
