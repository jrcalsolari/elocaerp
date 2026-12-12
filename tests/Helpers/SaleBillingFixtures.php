<?php

use App\Enums\ControlMode;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\TaxGroup;
use App\Models\TaxGroupIbsCbsRule;
use App\Models\TaxGroupIcmsRule;
use App\Models\Warehouse;
use App\Support\Fiscal\FiscalRates;

function saleBillingFixture(float $stockQty = 20): array
{
    return withTenant(function () use ($stockQty) {
        $warehouse = Warehouse::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();
        $address = $partner->addresses()->where('is_primary', true)->first()
            ?? $partner->addresses()->first();
        if (
            ! $address
            || blank($address->street)
            || blank($address->number)
            || blank($address->neighborhood)
            || blank($address->city)
            || blank($address->state)
            || blank($address->zip_code)
            || blank($address->ibge_code)
        ) {
            $partner->addresses()->where('is_primary', true)->update(['is_primary' => false]);
            $partner->addresses()->create([
                'type' => 'main',
                'street' => 'Rua do Cliente',
                'number' => '100',
                'neighborhood' => 'Centro',
                'city' => 'Sao Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
                'ibge_code' => '3550308',
                'is_primary' => true,
            ]);
        }

        $ncm = Ncm::query()->first() ?? Ncm::query()->create([
            'code' => '25232910',
            'description' => 'Cimento',
        ]);
        $taxGroup = TaxGroup::query()->create([
            'name' => 'Venda teste '.uniqid(),
            'active' => true,
        ]);
        $destState = strtoupper((string) ($partner->addresses()->where('is_primary', true)->value('state') ?: 'SP'));
        TaxGroupIcmsRule::query()->create([
            'tax_group_id' => $taxGroup->id,
            'state_code' => $destState,
            'rule_scope' => 'state',
            'cst' => '00',
            'rate_percent' => 18,
        ]);
        TaxGroupIbsCbsRule::query()->create([
            'tax_group_id' => $taxGroup->id,
            'cst_code' => FiscalRates::CST_IBS_INTEGRAL,
            'class_trib_code' => FiscalRates::CLASS_TRIB_INTEGRAL,
        ]);

        $product = Product::query()->create([
            'sku' => 'BILL-'.uniqid(),
            'name' => 'Produto faturamento',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 25,
            'ncm_id' => $ncm->id,
            'origin' => '0',
            'default_tax_group_id' => $taxGroup->id,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $stockQty, 'reserved_quantity' => 0],
        );

        return compact('warehouse', 'partner', 'product');
    });
}
