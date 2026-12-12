<?php

use App\Enums\ControlMode;
use App\Enums\PartnerType;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Models\TaxGroup;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    e2eCaptureCentralPdo();
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

afterEach(function () {
    e2eRestoreCentralPdo();
});

test('cadastro de produto exige nome e modo de controle', function () {
    $this->from(route('products.index'))
        ->post(route('products.store'), [])
        ->assertRedirect(route('products.index'))
        ->assertSessionHasErrors([
            'name' => 'O nome do produto é obrigatório.',
            'control_mode' => 'O modo de controle é obrigatório.',
        ]);
});

test('cadastro de produto persiste cada campo, variação e fornecedor', function () {
    $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Fornecedor E2E Produto',
        'document' => '81726354000110',
        'is_supplier' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $supplierId = withTenant(fn () => Partner::query()
        ->where('name', 'Fornecedor E2E Produto')
        ->value('id'));

    expect($supplierId)->not->toBeNull();

    [$ncmId, $taxGroupId] = withTenant(function () {
        $ncmId = Ncm::query()->create([
            'code' => '73084000',
            'description' => 'Andaime tubular',
        ])->id;
        $taxGroupId = TaxGroup::query()->create([
            'name' => 'Venda E2E andaime',
            'active' => true,
        ])->id;

        return [$ncmId, $taxGroupId];
    });

    $this->from(route('products.index'))
        ->post(route('products.store'), [
            'sku' => 'E2E-PROD-001',
            'gtin' => '7891000000991',
            'name' => 'Andaime E2E',
            'description' => 'Andaime tubular para locação',
            'control_mode' => ControlMode::QuantityUntracked->value,
            'status' => 'active',
            'unit' => 'UN',
            'sale_unit' => 'UN',
            'unit_conversion_factor' => 1,
            'cest' => '1234567',
            'origin' => '0',
            'ncm_id' => $ncmId,
            'default_tax_group_id' => $taxGroupId,
            'fci' => 'A1B2C3D4-E5F6-7890-ABCD-EF1234567890',
            'tax_benefit_code' => 'SP123456',
            'weight' => 12.5,
            'height' => 1.2,
            'width' => 0.8,
            'length' => 2.4,
            'stock_min' => 1,
            'stock_max' => 20,
            'sale_price' => 180.90,
            'cost_price' => 70.25,
            'accessory_cost' => 5.10,
            'other_costs' => 2.40,
            'commission_percent' => 7.5,
            'tracks_stock' => false,
            'enable_nf' => true,
            'has_variations' => true,
            'has_composition' => false,
            'sold_separately' => true,
            'pdv_enabled' => false,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'variants' => [[
                'sku' => 'E2E-VAR-001',
                'name' => 'Azul',
                'sale_price' => 190,
                'active' => true,
            ]],
            'suppliers' => [[
                'partner_id' => $supplierId,
                'supplier_sku' => 'FORN-AND-1',
                'cost_price' => 68.40,
                'lead_time_days' => 4,
                'is_primary' => true,
            ]],
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHasNoErrors();

    $productId = withTenant(function () use ($supplierId) {
        $product = Product::query()->where('sku', 'E2E-PROD-001')->first();

        expect($product)->not->toBeNull()
            ->and($product->gtin)->toBe('7891000000991')
            ->and($product->name)->toBe('Andaime E2E')
            ->and($product->description)->toBe('Andaime tubular para locação')
            ->and($product->control_mode)->toBe(ControlMode::QuantityUntracked)
            ->and($product->status)->toBe('active')
            ->and($product->unit)->toBe('UN')
            ->and($product->sale_unit)->toBe('UN')
            ->and((float) $product->unit_conversion_factor)->toBe(1.0)
            ->and($product->cest)->toBe('1234567')
            ->and($product->origin)->toBe('0')
            ->and($product->fci)->toBe('A1B2C3D4-E5F6-7890-ABCD-EF1234567890')
            ->and($product->tax_benefit_code)->toBe('SP123456')
            ->and((float) $product->weight)->toBe(12.5)
            ->and((float) $product->height)->toBe(1.2)
            ->and((float) $product->width)->toBe(0.8)
            ->and((float) $product->length)->toBe(2.4)
            ->and((float) $product->stock_min)->toBe(1.0)
            ->and((float) $product->stock_max)->toBe(20.0)
            ->and((float) $product->sale_price)->toBe(180.90)
            ->and((float) $product->cost_price)->toBe(70.25)
            ->and((float) $product->accessory_cost)->toBe(5.10)
            ->and((float) $product->other_costs)->toBe(2.40)
            ->and((float) $product->commission_percent)->toBe(7.5)
            ->and($product->is_service)->toBeFalse()
            ->and($product->tracks_stock)->toBeFalse()
            ->and($product->enable_nf)->toBeTrue()
            ->and($product->has_variations)->toBeTrue()
            ->and($product->has_composition)->toBeFalse()
            ->and($product->sold_separately)->toBeTrue()
            ->and($product->pdv_enabled)->toBeFalse()
            ->and($product->rental_enabled)->toBeTrue()
            ->and($product->sale_enabled)->toBeTrue();

        $variant = $product->variants()->first();
        $supplier = $product->suppliers()->first();

        expect($variant)->not->toBeNull()
            ->and($variant->sku)->toBe('E2E-VAR-001')
            ->and($variant->name)->toBe('Azul')
            ->and((float) $variant->sale_price)->toBe(190.0)
            ->and($variant->active)->toBeTrue()
            ->and($supplier)->not->toBeNull()
            ->and($supplier->partner_id)->toBe($supplierId)
            ->and($supplier->supplier_sku)->toBe('FORN-AND-1')
            ->and((float) $supplier->cost_price)->toBe(68.40)
            ->and((int) $supplier->lead_time_days)->toBe(4)
            ->and($supplier->is_primary)->toBeTrue();

        return $product->id;
    });

    $this->from(route('products.index'))
        ->put(route('products.update', $productId), [
            'name' => 'Andaime E2E Revisado',
            'control_mode' => ControlMode::QuantityUntracked->value,
            'sale_price' => 210,
            'description' => 'Descrição revisada',
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHasNoErrors();

    withTenant(function () use ($productId) {
        $product = Product::query()->findOrFail($productId);

        expect($product->name)->toBe('Andaime E2E Revisado')
            ->and((float) $product->sale_price)->toBe(210.0)
            ->and($product->description)->toBe('Descrição revisada')
            ->and($product->sku)->toBe('E2E-PROD-001');
    });
});
