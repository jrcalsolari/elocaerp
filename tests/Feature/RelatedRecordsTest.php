<?php

use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('edição de cliente carrega abas relacionadas no schema e lazy load de locações', function () {
    actingAsTenantUser();

    $client = withTenant(fn () => Partner::query()->where('is_client', true)->first());
    expect($client)->not->toBeNull();

    $otherClient = withTenant(fn () => Partner::query()
        ->where('is_client', true)
        ->whereKeyNot($client->id)
        ->first());

    $clientRentalIds = withTenant(fn () => CommercialDocument::query()
        ->where('type', 'rental')
        ->whereHas('parties', fn ($q) => $q->where('partner_id', $client->id))
        ->pluck('id')
        ->all());

    expect($clientRentalIds)->not->toBeEmpty();

    $this->get(route('partners.clients.index', [
        '_modal' => 'edit',
        '_record' => $client->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('partnerFormProps.relatedTabs')
            ->missing('modalProps.locacoesItems'));

    $response = $this->get(route('partners.clients.index', [
        '_modal' => 'edit',
        '_record' => $client->id,
        'tab' => 'locacoes',
    ]));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('modalProps.locacoesItems.data')
            ->where('modalProps.locacoesProfile', 'commercial_document'));

    $loadedIds = collect($response->original->getData()['page']['props']['modalProps']['locacoesItems']['data'])
        ->pluck('id')
        ->map(fn ($id) => (string) $id)
        ->all();

    foreach ($loadedIds as $id) {
        expect($clientRentalIds)->toContain($id);
    }

    if ($otherClient) {
        $otherRentalIds = withTenant(fn () => CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('parties', fn ($q) => $q->where('partner_id', $otherClient->id))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all());

        if ($otherRentalIds !== []) {
            expect(array_intersect($loadedIds, $otherRentalIds))->toBeEmpty();
        }
    }
});

test('edição de produto lazy load de movimentações e abas relacionadas', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('tracks_stock', true)->first());
    expect($product)->not->toBeNull();

    $this->get(route('products.edit', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('relatedTabs')
            ->missing('movimentacoesItems'));

    $this->get(route('products.edit', ['product' => $product, 'tab' => 'movimentacoes']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movimentacoesItems')
            ->where('movimentacoesProfile', 'stock_movement'));
});

test('edição de bem seriado lazy load de movimentações via asset_tab', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', 'serialized')->first());
    $asset = withTenant(fn () => Asset::query()->where('product_id', $product->id)->first());

    expect($product)->not->toBeNull();
    expect($asset)->not->toBeNull();

    $this->get(route('products.edit', [
        'product' => $product,
        'tab' => 'bens',
        '_asset_modal' => 'edit',
        '_asset_record' => $asset->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('assetRelatedTabs')
            ->missing('movimentacoesItems'));

    $this->get(route('products.edit', [
        'product' => $product,
        'tab' => 'bens',
        '_asset_modal' => 'edit',
        '_asset_record' => $asset->id,
        'asset_tab' => 'movimentacoes',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movimentacoesItems')
            ->where('movimentacoesProfile', 'stock_movement'));
});

test('modal create de cliente não inclui props de abas relacionadas', function () {
    actingAsTenantUser();

    $this->get(route('partners.clients.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('partnerFormProps.relatedTabs')
            ->where('modalProps', null));
});
