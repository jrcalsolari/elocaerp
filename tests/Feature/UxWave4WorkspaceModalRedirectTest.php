<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('GET create de orçamento redireciona para index limpo com flash workspace_modal', function () {
    actingAsTenantUser();

    $this->get(route('commercial.quotations.create', ['partner_id' => 'abc']))
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'quotation',
            'recordId' => null,
            'data' => ['partner_id' => 'abc'],
        ]);
});

test('GET create de locação redireciona para index limpo com flash workspace_modal', function () {
    actingAsTenantUser();

    $this->get(route('commercial.rentals.create'))
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'rental',
            'recordId' => null,
            'data' => [],
        ]);
});

test('GET create de venda redireciona para index limpo com flash workspace_modal', function () {
    actingAsTenantUser();

    $this->get(route('operation.sales.create'))
        ->assertRedirect(route('operation.sales.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'create',
            'recordId' => null,
            'data' => [],
        ]);
});

test('GET create de envio preserva document_id no flash e path limpo', function () {
    actingAsTenantUser();

    $this->get(route('operation.shipments.create', ['document_id' => 'doc-1']))
        ->assertRedirect(route('operation.shipments.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'create',
            'recordId' => null,
            'data' => ['document_id' => 'doc-1'],
        ]);
});
