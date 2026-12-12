<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';
require_once __DIR__.'/../Helpers/SaleBillingFixtures.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('venda aprovada sem NF-e autorizada pode ser reaberta para rascunho', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'status' => CommercialDocumentStatus::Approved->value,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->post(route('operation.sales.transition', $sale->id), [
        'status' => CommercialDocumentStatus::Approved->value,
    ])->assertRedirect();

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.reopen', $sale->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($sale) {
        $sale = $sale->fresh();
        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        expect($status)->toBe(CommercialDocumentStatus::Draft->value);
    });
});

test('listagem expõe devolução só com NF-e autorizada', function () {
    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = withTenant(fn () => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->latest()->first());

    $this->post(route('operation.sales.transition', $sale->id), [
        'status' => CommercialDocumentStatus::Approved->value,
    ])->assertRedirect();

    $this->get(route('operation.sales.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.can_generate_return', false)
            ->where('items.data.0.can_reopen_for_edit', true)
        );
});
