<?php

use App\Enums\ControlMode;
use App\Enums\PartnerType;
use App\Models\Branch;
use App\Models\ContactType;
use App\Models\CostCenter;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('centro de custo rejeita código duplicado', function () {
    CostCenter::query()->create(['code' => 'CC-DUP', 'name' => 'Centro A', 'active' => true]);

    $response = $this->post(route('settings.cost-centers.store'), [
        'code' => 'CC-DUP',
        'name' => 'Centro B',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('code');
    expect(CostCenter::query()->where('code', 'CC-DUP')->count())->toBe(1);
});

test('depósito rejeita código duplicado', function () {
    $branch = Branch::query()->first();

    Warehouse::query()->create([
        'branch_id' => $branch->id,
        'code' => 'WH-DUP',
        'name' => 'Depósito A',
        'active' => true,
    ]);

    $response = $this->post(route('settings.warehouses.store'), [
        'branch_id' => $branch->id,
        'code' => 'WH-DUP',
        'name' => 'Depósito B',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('code');
});

test('tipo de contato rejeita nome duplicado', function () {
    ContactType::query()->create(['name' => 'Contato Único', 'active' => true]);

    $response = $this->post(route('settings.contact-types.store'), [
        'name' => 'Contato Único',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('name');
});

test('canal de venda rejeita nome duplicado', function () {
    SalesChannel::query()->create(['name' => 'Canal Único', 'active' => true]);

    $response = $this->post(route('settings.sales-channels.store'), [
        'name' => 'Canal Único',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('name');
});

test('usuário autenticado pode listar canais de venda', function () {
    $this->get(route('settings.sales-channels.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Lookup/Index')
            ->where('title', 'Canais de venda')
        );
});

test('produto rejeita sku duplicado entre produtos', function () {
    Product::query()->create([
        'sku' => 'SKU-PROD-1',
        'name' => 'Produto Existente',
        'control_mode' => ControlMode::QuantityTracked,
        'is_service' => false,
    ]);

    $response = $this->post(route('products.store'), [
        'sku' => 'sku-prod-1',
        'name' => 'Outro Produto',
        'control_mode' => ControlMode::QuantityTracked->value,
    ]);

    $response->assertSessionHasErrors('sku');
});

test('sku de produto não conflita com sku de serviço', function () {
    Product::query()->create([
        'sku' => 'SKU-SHARED',
        'name' => 'Serviço Existente',
        'control_mode' => ControlMode::Service,
        'is_service' => true,
    ]);

    $response = $this->post(route('products.store'), [
        'sku' => 'SKU-SHARED',
        'name' => 'Produto Compatível',
        'control_mode' => ControlMode::QuantityTracked->value,
        'sale_enabled' => false,
    ]);

    $response->assertSessionHasNoErrors();
    expect(Product::query()->where('sku_key', 'SKU-SHARED')->count())->toBe(2);
});

test('serviço rejeita sku duplicado entre serviços', function () {
    Product::query()->create([
        'sku' => 'SRV-DUP',
        'name' => 'Serviço Existente',
        'control_mode' => ControlMode::Service,
        'is_service' => true,
    ]);

    $response = $this->post(route('services.store'), [
        'sku' => 'srv-dup',
        'name' => 'Outro Serviço',
    ]);

    $response->assertSessionHasErrors('sku');
});

test('filial rejeita cnpj duplicado', function () {
    Branch::query()->create([
        'name' => 'Filial A',
        'document' => '55666777000144',
        'active' => true,
    ]);

    $response = $this->post(route('branches.store'), [
        'name' => 'Filial B',
        'document' => '55.666.777/0001-44',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('document');
});

test('parceiro rejeita documento estrangeiro duplicado', function () {
    Partner::query()->create([
        'type' => PartnerType::Pf,
        'name' => 'Estrangeiro A',
        'foreign_document' => 'PASS-123',
        'is_client' => true,
    ]);

    $response = $this->post(route('partners.store'), [
        'type' => PartnerType::Pf->value,
        'name' => 'Estrangeiro B',
        'foreign_document' => 'pass-123',
        'is_client' => true,
    ]);

    $response->assertSessionHasErrors('foreign_document');
});

test('update de produto ignora o próprio sku', function () {
    $product = Product::query()->create([
        'sku' => 'SKU-SELF',
        'name' => 'Produto Próprio',
        'control_mode' => ControlMode::QuantityTracked,
        'is_service' => false,
    ]);

    $response = $this->put(route('products.update', $product), [
        'sku' => 'sku-self',
        'name' => 'Produto Próprio Atualizado',
        'control_mode' => ControlMode::QuantityTracked->value,
    ]);

    $response->assertSessionHasNoErrors();
});
