<?php

use App\Models\Asset;
use App\Models\Inspection;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\Tabs\OperationCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('vistoria aprovada não entra nas pendentes do cockpit', function () {
    actingAsTenantUser();

    $pending = fn () => collect(app(OperationCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'pending_inspections')['value'];
    $before = $pending();

    Inspection::query()->create([
        'status' => 'approved',
        'number' => 'VIST-QA-APPROVED',
        'occurred_at' => now(),
    ]);

    $drilldown = app(CockpitDrilldownService::class)->resolve('pending_inspections');

    expect($pending())->toBe($before)
        ->and(collect($drilldown['rows'])->pluck('reference'))->not->toContain('VIST-QA-APPROVED')
        ->and($drilldown['listParams']['tql'])->toBe('status = "pending"');
});

test('envio entregue não entra nos envios abertos do cockpit', function () {
    actingAsTenantUser();

    $open = fn () => collect(app(OperationCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'open_shipments')['value'];
    $before = $open();

    Shipment::query()->create([
        'status' => 'delivered',
        'number' => 'ENV-QA-DELIVERED',
        'occurred_at' => now(),
    ]);

    $drilldown = app(CockpitDrilldownService::class)->resolve('open_shipments');

    expect($open())->toBe($before)
        ->and($drilldown['listParams']['tql'])->toContain('delivered');
});

test('listagem de vistorias inclui o bem mesmo sem inspetor (OP-013)', function () {
    actingAsTenantUser();

    [$serial, $inspectionId] = withTenant(function () {
        $asset = Asset::query()->first();

        if ($asset === null) {
            $product = Product::query()->create([
                'sku' => 'INSP-BEM-'.uniqid(),
                'name' => 'Gerador vistoria',
                'control_mode' => 'serialized',
                'tracks_stock' => true,
                'status' => 'active',
            ]);

            $asset = Asset::query()->create([
                'product_id' => $product->id,
                'serial_number' => 'SN-INSP-OP013',
                'asset_tag' => 'PAT-INSP-OP013',
                'status' => 'available',
            ]);
        }

        $inspection = Inspection::query()->create([
            'asset_id' => $asset->id,
            'status' => 'pending',
            'occurred_at' => now(),
            'notes' => 'Vistoria sem inspetor no seed',
        ]);

        expect($inspection->inspector_id)->toBeNull();

        return [$asset->serial_number ?: $asset->asset_tag, $inspection->id];
    });

    $response = $this->get(route('operation.inspections.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Inspections/Index')->has('items.data'));

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $row = $rows->first(fn (array $item) => ($item['id'] ?? null) === $inspectionId);

    expect($row)->not->toBeNull();
    expect($row['asset']['serial_number'] ?? $row['asset']['asset_tag'] ?? null)->not->toBeNull();
    expect($row['asset_label'] ?? null)->toBe($serial);
    expect($row['inspector_name'] ?? null)->toBeNull();
    expect($row['inspected_at'] ?? null)->not->toBeNull();
});

test('listagem de vistorias mostra o produto do movimento quando não há bem seriado', function () {
    actingAsTenantUser();

    [$productName, $inspectionId] = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'AND-INSP-'.uniqid(),
            'name' => 'Andaime vistoria quantitativa',
            'control_mode' => 'quantity_tracked',
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $return = ReturnEntry::query()->create([
            'status' => 'completed',
            'occurred_at' => now(),
        ]);

        $return->items()->create([
            'product_id' => $product->id,
            'quantity' => 4,
        ]);

        $inspection = Inspection::query()->create([
            'predecessor_id' => $return->id,
            'status' => 'approved',
            'inspected_at' => now(),
            'notes' => 'Vistoria de item quantitativo',
        ]);

        return [$product->name, $inspection->id];
    });

    $response = $this->get(route('operation.inspections.index'));

    $response->assertOk();

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $row = $rows->first(fn (array $item) => ($item['id'] ?? null) === $inspectionId);

    expect($row)->not->toBeNull();
    expect($row['asset'] ?? null)->toBeNull();
    expect($row['asset_label'] ?? null)->toBe($productName);
});

test('criar vistoria autentica preenche o inspetor com o usuário atual', function () {
    $user = actingAsTenantUser();

    $asset = withTenant(fn () => Asset::query()->first());

    $this->post(route('operation.inspections.store'), [
        'asset_id' => $asset->id,
        'inspected_at' => now()->toDateString(),
        'notes' => 'Laudo com inspetor',
    ])->assertRedirect();

    $created = withTenant(fn () => Inspection::query()->where('notes', 'Laudo com inspetor')->first());

    expect($created)->not->toBeNull();
    expect($created->inspector_id)->toBe($user->id);

    $response = $this->get(route('operation.inspections.index'));
    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $row = $rows->first(fn (array $item) => ($item['id'] ?? null) === $created->id);

    expect($row['inspector_name'] ?? null)->toBe($user->name);
});

test('modal show de vistoria carrega retorno vinculado sem colunas legadas', function () {
    actingAsTenantUser();

    $inspectionId = withTenant(function () {
        $return = ReturnEntry::query()->create([
            'status' => 'completed',
            'occurred_at' => now(),
        ]);

        $inspection = Inspection::query()->create([
            'predecessor_id' => $return->id,
            'status' => 'pending',
            'inspected_at' => now(),
            'notes' => 'Vistoria modal show',
        ]);

        return $inspection->id;
    });

    $this->get(route('operation.inspections.index', [
        '_modal' => 'show',
        '_record' => $inspectionId,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Inspections/Index')
            ->has('modalProps.record.id')
            ->where('modalProps.record.id', $inspectionId)
            ->has('modalProps.record.return_entry'));
});

test('criar vistoria com retorno vinculado valida documento de retorno', function () {
    actingAsTenantUser();

    [$returnId, $asset] = withTenant(function () {
        $return = ReturnEntry::query()->create([
            'status' => 'completed',
            'occurred_at' => now(),
        ]);

        return [$return->id, Asset::query()->first()];
    });

    $this->post(route('operation.inspections.store'), [
        'return_id' => $returnId,
        'asset_id' => $asset->id,
        'inspected_at' => now()->toDateString(),
        'notes' => 'Laudo com retorno',
    ])->assertRedirect();

    withTenant(function () use ($returnId) {
        $inspection = Inspection::query()->where('notes', 'Laudo com retorno')->first();

        expect($inspection)->not->toBeNull();
        expect($inspection->predecessor_id)->toBe($returnId);
    });
});
