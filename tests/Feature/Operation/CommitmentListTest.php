<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Services\Operation\LogisticsDashboard;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('reserva de locação entra no card aguardam retorno', function () {
    actingAsTenantUser();

    $returnCard = fn () => collect(app(LogisticsDashboard::class)->commitments()['kpis'])
        ->firstWhere('key', 'return');
    $before = $returnCard()['value'];

    OperationalCommitment::query()->create([
        'product_id' => Product::query()->value('id'),
        'commitment_type' => CommitmentType::Rental,
        'availability_type' => AvailabilityType::Reserved,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'quantity' => 1,
        'status' => 'active',
    ]);

    $card = $returnCard();

    expect($card['value'])->toBe($before + 1)
        ->and($card['filter'])->toBe('status = "active" AND commitment_type = "rental"');
});

test('listagem de reservas exibe compromissos da locação (OP-012)', function () {
    actingAsTenantUser();

    [$documentNumber, $productName, $commitmentId, $start, $end] = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'RSV-'.uniqid(),
            'name' => 'Andaime reserva OP-012',
            'control_mode' => 'quantity_tracked',
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'number' => 'LOC-RSV-012',
            'total' => 150,
        ]);

        $start = now()->toDateString();
        $end = now()->addDays(5)->toDateString();

        $commitment = OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => 2,
            'status' => 'active',
        ]);

        return [$document->number, $product->name, $commitment->id, $start, $end];
    });

    $response = $this->get(route('operation.commitments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Commitments/Index')
        ->has('items.data')
        ->has('summary.active')
        ->has('tqlSchema')
        ->has('fieldLabels')
    );

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $row = $rows->first(fn (array $item) => ($item['id'] ?? null) === $commitmentId);

    expect($row)->not->toBeNull();
    expect($row['document']['number'] ?? null)->toBe($documentNumber);
    expect($row['product']['name'] ?? null)->toBe($productName);
    expect($row['status'] ?? null)->toBe('active');
    expect($row['commitment_type'] ?? null)->toBe(CommitmentType::Reservation->value);
    expect(substr((string) ($row['start_date'] ?? ''), 0, 10))->toBe($start);
    expect(substr((string) ($row['end_date'] ?? ''), 0, 10))->toBe($end);
    expect((float) ($row['quantity'] ?? 0))->toBe(2.0);
});

test('overlay show devolve o compromisso pedido', function () {
    actingAsTenantUser();

    $commitmentId = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'RSV-SHOW-'.uniqid(),
            'name' => 'Gerador show reserva',
            'control_mode' => 'serialized',
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-RSV-SHOW',
            'asset_tag' => 'PAT-RSV-SHOW',
            'status' => 'reserved',
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'number' => 'LOC-RSV-SHOW',
            'total' => 80,
        ]);

        return OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Allocation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ])->id;
    });

    $response = $this->get(route('operation.commitments.index', [
        '_modal' => 'show',
        '_record' => $commitmentId,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Commitments/Index')
        ->where('modalProps.record.id', $commitmentId)
        ->where('modalProps.record.asset.serial_number', 'SN-RSV-SHOW')
        ->where('modalProps.record.document.number', 'LOC-RSV-SHOW')
    );
});

test('chip aguardando alocação lista compromisso sem bem', function () {
    actingAsTenantUser();

    [$waitingId, $allocatedId] = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'RSV-WAIT-'.uniqid(),
            'name' => 'Plataforma aguardando S/N',
            'control_mode' => 'serialized',
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-ALOCADO',
            'asset_tag' => 'PAT-ALOCADO',
            'status' => 'reserved',
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'number' => 'LOC-RSV-WAIT',
            'total' => 90,
        ]);

        $waiting = OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        $allocated = OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Allocation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        return [$waiting->id, $allocated->id];
    });

    $response = $this->get(route('operation.commitments.index', [
        'summary_card' => 'awaiting_allocation',
    ]));

    $response->assertOk();

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $ids = $rows->pluck('id');

    expect($ids)->toContain($waitingId);
    expect($ids)->not->toContain($allocatedId);

    $summary = $response->original->getData()['page']['props']['summary'];
    expect($summary['awaiting_allocation']['count'] ?? 0)->toBeGreaterThanOrEqual(1);
});

test('visão kanban agrupa reservas pela situação', function () {
    actingAsTenantUser();

    $this->get(route('operation.commitments.index', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Commitments/Index')
            ->where('filters.view', 'kanban')
            ->has('kanban.columns', 3)
            ->where('kanban.columns.0.key', 'active')
            ->where('kanban.columns.1.key', 'completed')
            ->where('kanban.columns.2.key', 'cancelled')
        );
});

test('busca encontra compromisso pelo número da locação', function () {
    actingAsTenantUser();

    $commitmentId = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'RSV-SRC-'.uniqid(),
            'name' => 'Betoneira busca',
            'control_mode' => 'quantity_tracked',
            'tracks_stock' => true,
            'status' => 'active',
        ]);

        $document = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'approved',
            'number' => 'LOC-BUSCA-RSV',
            'total' => 40,
        ]);

        return OperationalCommitment::query()->create([
            'commercial_document_id' => $document->id,
            'product_id' => $product->id,
            'commitment_type' => CommitmentType::Rental,
            'availability_type' => AvailabilityType::Rented,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(1)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ])->id;
    });

    $response = $this->get(route('operation.commitments.index', [
        'search' => 'LOC-BUSCA-RSV',
    ]));

    $response->assertOk();

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    expect($rows->pluck('id'))->toContain($commitmentId);
});
