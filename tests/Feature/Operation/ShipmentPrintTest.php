<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\PrintLayouts\PrintLayoutService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(PrintLayoutService::class)->ensureDefaults();
});

test('impressão de romaneio de envio mostra locação, itens e depósito', function () {
    $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
    $warehouse->update(['name' => 'Depósito Romaneio QA']);

    $product = Product::query()->create([
        'sku' => 'ROM-QA-'.uniqid(),
        'name' => 'Andaime romaneio QA',
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'rental_enabled' => true,
        'sale_enabled' => false,
        'status' => 'active',
    ]);

    $rental = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => CommercialDocumentStatus::Active,
        'number' => 'LOC-ROM-2026-001',
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'subtotal' => 80,
        'total' => 80,
    ]);

    $shipment = Shipment::query()->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'status' => 'shipped',
        'occurred_at' => now(),
        'notes' => 'Romaneio de teste QA',
    ]);

    $shipment->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
    ]);

    $this->get(route('operation.shipments.print', $shipment))
        ->assertOk()
        ->assertSee('LOC-ROM-2026-001', false)
        ->assertSee('Andaime romaneio QA', false)
        ->assertSee('Depósito Romaneio QA', false)
        ->assertSee('Romaneio de teste QA', false);
});

test('impressão de romaneio format pdf retorna application/pdf', function () {
    $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
    $product = Product::query()->where('is_service', false)->firstOrFail();

    $rental = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => CommercialDocumentStatus::Active,
        'number' => 'LOC-ROM-PDF-001',
        'total' => 10,
    ]);

    $shipment = Shipment::query()->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'status' => 'shipped',
        'occurred_at' => now(),
    ]);

    $shipment->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
    ]);

    $response = $this->get(route('operation.shipments.print', $shipment).'?format=pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});
