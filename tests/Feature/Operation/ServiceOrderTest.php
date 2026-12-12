<?php

use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use App\Models\FinancialTitle;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Reports\Engines\CommercialDocumentReportEngine;
use App\Reports\ReportCatalog;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\Tabs\GeneralCockpitTab;
use App\Services\Cockpit\Tabs\ServiceOrderCockpitTab;
use App\Services\Operation\ServiceOrderDashboard;
use App\Services\Operation\TicketService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function serviceOrderFixtures(): array
{
    return withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $warehouse = Warehouse::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();
        $technician = Partner::query()->where('is_employee', true)->first()
            ?? Partner::query()->create([
                'legal_name' => 'Técnico Teste',
                'name' => 'Técnico Teste',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ]);

        $partProduct = Product::query()->create([
            'sku' => 'OS-PART-'.uniqid(),
            'name' => 'Peça O.S.',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 50,
        ]);

        $serviceProduct = Product::query()->create([
            'sku' => 'OS-SRV-'.uniqid(),
            'name' => 'Mão de obra O.S.',
            'is_service' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 120,
        ]);

        return compact('branch', 'warehouse', 'partner', 'technician', 'partProduct', 'serviceProduct');
    });
}

test('usuário autenticado pode criar ordem de serviço com cliente, itens, equipamento e técnico', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    $response = $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'technician_ids' => [$fixtures['technician']->id],
        'priority' => 'high',
        'entry_at' => now()->format('Y-m-d H:i'),
        'due_at' => now()->addDay()->format('Y-m-d H:i'),
        'equipments' => [[
            'name' => 'Notebook cliente',
            'brand' => 'Dell',
            'serial' => 'SN-123',
            'defects' => 'Não liga',
        ]],
        'equipment_source' => 'standalone',
        'items' => [
            [
                'product_id' => $fixtures['partProduct']->id,
                'quantity' => 1,
                'unit_price' => 50,
                'is_service' => false,
            ],
            [
                'product_id' => $fixtures['serviceProduct']->id,
                'quantity' => 1,
                'unit_price' => 120,
                'is_service' => true,
            ],
        ],
    ]);

    $response->assertRedirect(route('operation.service-orders.index'));

    withTenant(function () use ($fixtures) {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order)->not->toBeNull()
            ->and($order->number)->toStartWith('OS-')
            ->and($order->status)->toBe('open')
            ->and($order->priority?->value ?? $order->priority)->toBe('high')
            ->and($order->parties()->where('role', 'customer')->where('partner_id', $fixtures['partner']->id)->exists())->toBeTrue()
            ->and($order->parties()->where('role', 'technician')->where('partner_id', $fixtures['technician']->id)->exists())->toBeTrue()
            ->and($order->items)->toHaveCount(2)
            ->and($order->metadata['equipments'][0]['name'])->toBe('Notebook cliente');
    });
});

test('ordem de serviço pode ser atualizada e transicionada até concretizada', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipments' => [['name' => 'Impressora', 'defects' => 'Papel preso']],
        'items' => [[
            'product_id' => $fixtures['serviceProduct']->id,
            'quantity' => 1,
            'unit_price' => 80,
            'is_service' => true,
        ]],
    ])->assertRedirect();

    $order = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::ServiceOrder)
        ->latest()
        ->first());

    $this->put(route('operation.service-orders.update', $order), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'priority' => 'urgent',
        'notes' => 'Cliente aguardando retirada',
        'equipments' => [[
            'name' => 'Impressora HP',
            'defects' => 'Papel preso',
            'report' => 'Rolo substituído',
        ]],
        'items' => [[
            'product_id' => $fixtures['serviceProduct']->id,
            'quantity' => 1,
            'unit_price' => 90,
            'is_service' => true,
        ]],
    ])->assertRedirect();

    withTenant(function () use ($order) {
        $fresh = $order->fresh();
        expect($fresh->notes)->toBe('Cliente aguardando retirada')
            ->and($fresh->priority?->value ?? $fresh->priority)->toBe('urgent')
            ->and($fresh->metadata['equipments'][0]['report'])->toBe('Rolo substituído');
    });

    $this->post(route('operation.service-orders.transition', $order), ['status' => 'in_progress'])
        ->assertRedirect();
    $this->post(route('operation.service-orders.transition', $order), ['status' => 'completed'])
        ->assertRedirect();

    withTenant(function () use ($order, $fixtures) {
        $fresh = $order->fresh();
        expect($fresh->status)->toBe('completed');

        expect(DocumentStatusInterval::query()
            ->where('commercial_document_id', $fresh->id)
            ->count())->toBeGreaterThanOrEqual(2);

        expect(FinancialTitle::query()
            ->where('commercial_document_id', $fresh->id)
            ->where('partner_id', $fixtures['partner']->id)
            ->exists())->toBeTrue();
    });
});

test('segunda conversão de chamado para O.S. é bloqueada', function () {
    actingAsTenantUser();

    $ticket = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        return app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Duplicidade O.S.',
        ]);
    });

    $this->post(route('operation.tickets.convert-service-order', $ticket))->assertRedirect();
    $this->post(route('operation.tickets.convert-service-order', $ticket))
        ->assertSessionHasErrors('service_order');
});

test('listagem de ordens de serviço expõe props comerciais', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.service-orders.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/ServiceOrders/Index')
        ->has('createFormProps.partners')
        ->has('createFormProps.technicians')
        ->has('tqlSchema')
        ->where('tqlSchema.values.status.0.id', 'open')
        ->where('tqlSchema.values.status.0.name', 'Em aberto')
        ->where('tqlSchema.values.status.4.id', 'cancelled')
        ->where('tqlSchema.values.status.4.name', 'Cancelada')
    );
});

test('listagem de ordens de serviço no modo kanban devolve colunas de situação', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.service-orders.index', ['view' => 'kanban']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/ServiceOrders/Index')
        ->where('filters.view', 'kanban')
        ->has('kanban.columns')
        ->where('kanban.columns.0.key', 'open')
    );
});

test('ordem de serviço vincula equipamento de contrato ativo', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$rental, $asset, $product] = withTenant(function () use ($fixtures) {
        $product = Product::query()->create([
            'sku' => 'OS-RENT-'.uniqid(),
            'name' => 'Gerador locado',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 500,
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-RENT-'.uniqid(),
            'status' => 'rented',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'branch_id' => $fixtures['branch']->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 500,
            'total' => 500,
        ]);

        $rental->attachParty($fixtures['partner']->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
            'total' => 500,
            'sort_order' => 0,
        ]);

        OperationalCommitment::query()->create([
            'commercial_document_id' => $rental->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        return [$rental, $asset, $product];
    });

    $response = $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'rental',
        'rental_id' => $rental->id,
        'equipments' => [[
            'name' => 'Gerador locado',
            'asset_id' => $asset->id,
            'product_id' => $product->id,
            'defects' => 'Não liga',
        ]],
        'items' => [[
            'product_id' => $fixtures['serviceProduct']->id,
            'quantity' => 1,
            'unit_price' => 120,
            'is_service' => true,
        ]],
    ]);

    $response->assertRedirect(route('operation.service-orders.index'));

    withTenant(function () use ($fixtures, $rental, $asset) {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order)->not->toBeNull()
            ->and($order->metadata['equipment_source'])->toBe('rental')
            ->and($order->metadata['rental_id'])->toBe($rental->id)
            ->and($order->metadata['equipments'][0]['asset_id'])->toBe($asset->id)
            ->and($order->metadata['equipments'][0]['serial'])->toBe($asset->serial_number)
            ->and($order->parties()->where('role', 'customer')->where('partner_id', $fixtures['partner']->id)->exists())->toBeTrue();
    });
});

test('ordem de serviço preenche identificação do equipamento a partir do bem seriado', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$asset] = withTenant(function () {
        $product = Product::query()->create([
            'sku' => 'OS-ASSET-'.uniqid(),
            'name' => 'Betoneira 400L',
            'control_mode' => ControlMode::Serialized,
            'sale_enabled' => true,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'asset_tag' => 'BEM-400L',
            'serial_number' => 'SN-BEM-400L',
            'manufacturer' => 'Tramontina',
            'model' => 'BT-400',
            'status' => 'available',
        ]);

        return [$asset];
    });

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'standalone',
        'equipments' => [[
            'asset_id' => $asset->id,
            'defects' => 'Motor travando',
        ]],
    ])->assertRedirect(route('operation.service-orders.index'));

    withTenant(function () {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order->metadata['equipments'][0]['name'])->toBe('Betoneira 400L')
            ->and($order->metadata['equipments'][0]['brand'])->toBe('Tramontina')
            ->and($order->metadata['equipments'][0]['model'])->toBe('BT-400')
            ->and($order->metadata['equipments'][0]['serial'])->toBe('SN-BEM-400L');
    });
});

test('ordem de serviço de estoque exige o bem e grava a origem', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'stock',
        'equipments' => [['name' => 'Sem bem']],
    ])->assertSessionHasErrors('equipments.0.asset_id');

    $asset = withTenant(fn () => Asset::query()->create([
        'product_id' => Product::query()->create([
            'sku' => 'OS-STOCK-'.uniqid(),
            'name' => 'Compactador de solo',
            'control_mode' => ControlMode::Serialized,
            'sale_enabled' => true,
            'status' => 'active',
        ])->id,
        'asset_tag' => 'EST-01',
        'serial_number' => 'SN-EST-01',
        'status' => 'available',
    ]));

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'stock',
        'equipments' => [[
            'asset_id' => $asset->id,
            'defects' => 'Vibração irregular',
        ]],
    ])->assertRedirect(route('operation.service-orders.index'));

    withTenant(function () use ($asset) {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order->metadata['equipment_source'])->toBe('stock')
            ->and($order->metadata['equipments'][0]['asset_id'])->toBe($asset->id)
            ->and($order->metadata['equipments'][0]['name'])->toBe('Compactador de solo');
    });
});

test('ordem de serviço de terceiro exige descrição e não aceita bem do estoque', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'third_party',
        'equipments' => [['brand' => 'Bosch']],
    ])->assertSessionHasErrors('equipments.0.name');

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'third_party',
        'equipments' => [[
            'name' => 'Furadeira do cliente',
            'brand' => 'Bosch',
            'defects' => 'Não gira',
        ]],
    ])->assertRedirect(route('operation.service-orders.index'));

    withTenant(function () {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order->metadata['equipment_source'])->toBe('third_party')
            ->and($order->metadata['equipments'][0]['name'])->toBe('Furadeira do cliente')
            ->and($order->metadata['rental_id'] ?? null)->toBeNull();
    });
});

test('ordem de serviço rejeita equipamento fora do contrato informado', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$rental, $foreignAsset, $product] = withTenant(function () use ($fixtures) {
        $product = Product::query()->create([
            'sku' => 'OS-RENT2-'.uniqid(),
            'name' => 'Compressor',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'status' => 'active',
        ]);

        $foreignAsset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-FOREIGN-'.uniqid(),
            'status' => 'available',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'branch_id' => $fixtures['branch']->id,
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->attachParty($fixtures['partner']->id, 'customer');

        return [$rental, $foreignAsset, $product];
    });

    $this->from(route('operation.service-orders.index'))
        ->post(route('operation.service-orders.store'), [
            'branch_id' => $fixtures['branch']->id,
            'partner_id' => $fixtures['partner']->id,
            'equipment_source' => 'rental',
            'rental_id' => $rental->id,
            'equipments' => [[
                'name' => 'Compressor',
                'asset_id' => $foreignAsset->id,
                'product_id' => $product->id,
            ]],
        ])
        ->assertRedirect(route('operation.service-orders.index'))
        ->assertSessionHasErrors('equipments.0.asset_id');
});

test('atualização rejeita contrato do cliente anterior após troca de parceiro', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$rental, $asset, $product, $otherPartner] = withTenant(function () use ($fixtures) {
        $product = Product::query()->create([
            'sku' => 'OS-UPD-'.uniqid(),
            'name' => 'Equipamento locado update',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-UPD-'.uniqid(),
            'status' => 'rented',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'branch_id' => $fixtures['branch']->id,
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->attachParty($fixtures['partner']->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total' => 100,
            'sort_order' => 0,
        ]);

        OperationalCommitment::query()->create([
            'commercial_document_id' => $rental->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        $otherPartner = Partner::query()->create([
            'legal_name' => 'Cliente O.S. Update',
            'name' => 'Cliente O.S. Update',
            'type' => 'pf',
            'is_client' => true,
            'status' => 'active',
        ]);

        return [$rental, $asset, $product, $otherPartner];
    });

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'rental',
        'rental_id' => $rental->id,
        'equipments' => [[
            'name' => 'Equipamento locado update',
            'asset_id' => $asset->id,
            'product_id' => $product->id,
        ]],
    ])->assertRedirect();

    $order = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::ServiceOrder)
        ->latest()
        ->first());

    $this->from(route('operation.service-orders.index'))
        ->put(route('operation.service-orders.update', $order), [
            'branch_id' => $fixtures['branch']->id,
            'warehouse_id' => $fixtures['warehouse']->id,
            'partner_id' => $otherPartner->id,
            'equipment_source' => 'rental',
            'rental_id' => $rental->id,
            'equipments' => [[
                'name' => 'Equipamento locado update',
                'asset_id' => $asset->id,
                'product_id' => $product->id,
            ]],
        ])
        ->assertRedirect(route('operation.service-orders.index'))
        ->assertSessionHasErrors('rental_id');
});

test('atualização rejeita equipamento que não pertence ao contrato selecionado', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$rental, $asset, $product, $foreignAsset] = withTenant(function () use ($fixtures) {
        $product = Product::query()->create([
            'sku' => 'OS-UPD2-'.uniqid(),
            'name' => 'Produto contrato',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'status' => 'active',
        ]);

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-UPD2-'.uniqid(),
            'status' => 'rented',
        ]);

        $foreignAsset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-FOREIGN2-'.uniqid(),
            'status' => 'available',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'branch_id' => $fixtures['branch']->id,
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->attachParty($fixtures['partner']->id, 'customer');
        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total' => 100,
            'sort_order' => 0,
        ]);

        OperationalCommitment::query()->create([
            'commercial_document_id' => $rental->id,
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'quantity' => 1,
            'status' => 'active',
        ]);

        return [$rental, $asset, $product, $foreignAsset];
    });

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'rental',
        'rental_id' => $rental->id,
        'equipments' => [[
            'name' => 'Produto contrato',
            'asset_id' => $asset->id,
            'product_id' => $product->id,
        ]],
    ])->assertRedirect();

    $order = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::ServiceOrder)
        ->latest()
        ->first());

    $this->from(route('operation.service-orders.index'))
        ->put(route('operation.service-orders.update', $order), [
            'branch_id' => $fixtures['branch']->id,
            'partner_id' => $fixtures['partner']->id,
            'equipment_source' => 'rental',
            'rental_id' => $rental->id,
            'equipments' => [[
                'name' => 'Produto contrato',
                'asset_id' => $foreignAsset->id,
                'product_id' => $product->id,
            ]],
        ])
        ->assertRedirect(route('operation.service-orders.index'))
        ->assertSessionHasErrors('equipments.0.asset_id');
});

test('atualização em modo avulso descarta rental_id enviado indevidamente', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    [$rental] = withTenant(function () use ($fixtures) {
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'branch_id' => $fixtures['branch']->id,
            'subtotal' => 50,
            'total' => 50,
        ]);
        $rental->attachParty($fixtures['partner']->id, 'customer');

        return [$rental];
    });

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'standalone',
        'equipments' => [['name' => 'Notebook avulso', 'defects' => 'Tela quebrada']],
    ])->assertRedirect();

    $order = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::ServiceOrder)
        ->latest()
        ->first());

    $this->put(route('operation.service-orders.update', $order), [
        'branch_id' => $fixtures['branch']->id,
        'partner_id' => $fixtures['partner']->id,
        'equipment_source' => 'standalone',
        'rental_id' => $rental->id,
        'equipments' => [['name' => 'Notebook avulso atualizado', 'defects' => 'Tela substituída']],
    ])->assertRedirect();

    withTenant(function () use ($order) {
        $fresh = $order->fresh();
        expect($fresh->metadata['equipment_source'])->toBe('standalone')
            ->and($fresh->metadata)->not->toHaveKey('rental_id')
            ->and($fresh->metadata['equipments'][0]['name'])->toBe('Notebook avulso atualizado');
    });
});

test('ordem de serviço persiste tipo de manutenção no metadata e relatório', function () {
    actingAsTenantUser();

    $fixtures = serviceOrderFixtures();

    $this->post(route('operation.service-orders.store'), [
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'partner_id' => $fixtures['partner']->id,
        'maintenance_type' => 'technical_assistance',
        'equipments' => [[
            'name' => 'Servidor rack',
            'defects' => 'Sem rede',
        ]],
        'equipment_source' => 'standalone',
        'items' => [[
            'product_id' => $fixtures['serviceProduct']->id,
            'quantity' => 1,
            'unit_price' => 150,
            'is_service' => true,
        ]],
    ])->assertRedirect();

    withTenant(function () {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->latest()
            ->first();

        expect($order->metadata['maintenance_type'])->toBe('technical_assistance');

        $definition = ReportCatalog::findOrFail('os.ordens');
        $result = app(CommercialDocumentReportEngine::class)->run(
            $definition,
            [
                'date_from' => now()->subDay()->toDateString(),
                'date_to' => now()->addDay()->toDateString(),
            ],
            ['maintenance_type', 'number'],
        );

        $row = collect($result->rows)->first(
            fn (array $entry) => $entry['number'] === $order->number,
        );

        expect($row)->not->toBeNull()
            ->and($row['maintenance_type'])->toBe('Assistência técnica');
    });
});

test('ordem em aberto com saída vencida aparece no painel', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-QA-LATE',
        'status' => 'open',
        'due_at' => now()->subDays(2),
        'subtotal' => 10,
        'total' => 10,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-QA-CANCELLED',
        'status' => 'cancelled',
        'due_at' => now()->subDays(2),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $overdue = CommercialDocument::query()
        ->where('type', CommercialDocumentType::ServiceOrder)
        ->whereIn('status', ['open', 'in_progress', 'waiting_parts'])
        ->whereNotNull('due_at')
        ->where('due_at', '<', now()->startOfDay())
        ->count();

    $dashboard = app(ServiceOrderDashboard::class)->overview();
    $insight = collect($dashboard['insights'])->firstWhere('title', 'Saída vencida');
    $expected = $overdue === 1
        ? '1 ordem em aberto já passou da saída prevista.'
        : $overdue.' ordens em aberto já passaram da saída prevista.';

    expect($insight['body'] ?? '')->toBe($expected)
        ->and($dashboard['kpis'][0]['hint'])->toContain('saída vencida');
});

test('cockpit geral não conta serviço como produto nem envio entregue como aberto', function () {
    actingAsTenantUser();

    $widget = fn (string $tab, string $key) => collect(app($tab)->metrics()['widgets'])->firstWhere('key', $key)['value'];
    $productsBefore = $widget(GeneralCockpitTab::class, 'products_count');
    $shipmentsBefore = $widget(GeneralCockpitTab::class, 'open_shipments');
    $overdueBefore = $widget(ServiceOrderCockpitTab::class, 'deadline_overdue');

    Product::query()->create([
        'sku' => 'SRV-QA-COCKPIT',
        'name' => 'Serviço cockpit',
        'is_service' => true,
        'status' => 'active',
    ]);

    Shipment::query()->create([
        'status' => 'delivered',
        'number' => 'ENV-QA-GERAL',
        'occurred_at' => now(),
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-QA-DONE-COCKPIT',
        'status' => 'completed',
        'due_at' => now()->subDay(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $drilldown = app(CockpitDrilldownService::class)->resolve('partners_count');

    expect($widget(GeneralCockpitTab::class, 'products_count'))->toBe($productsBefore)
        ->and($widget(GeneralCockpitTab::class, 'open_shipments'))->toBe($shipmentsBefore)
        ->and($widget(ServiceOrderCockpitTab::class, 'deadline_overdue'))->toBe($overdueBefore)
        ->and($drilldown['listRoute'])->toBe('partners.index');
});
