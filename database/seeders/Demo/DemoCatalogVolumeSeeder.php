<?php

namespace Database\Seeders\Demo;

use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\PriceTableItem;
use App\Models\PriceTableItemPeriod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Services\Stock\StockService;
use Illuminate\Database\Seeder;

class DemoCatalogVolumeSeeder extends Seeder
{
    /** @var list<array{sku: string, name: string, mode: ControlMode, price: float, category: string, serials?: int}> */
    private array $catalog = [
        ['sku' => 'BET-400', 'name' => 'Betoneira 400L', 'mode' => ControlMode::Serialized, 'price' => 350, 'category' => 'Betoneiras', 'serials' => 8],
        ['sku' => 'BET-200', 'name' => 'Betoneira 200L', 'mode' => ControlMode::Serialized, 'price' => 220, 'category' => 'Betoneiras', 'serials' => 6],
        ['sku' => 'COMP-PLACA', 'name' => 'Placa vibratória 100kg', 'mode' => ControlMode::Serialized, 'price' => 180, 'category' => 'Compactação', 'serials' => 5],
        ['sku' => 'COMP-SAPO', 'name' => 'Compactador sapo 60kg', 'mode' => ControlMode::Serialized, 'price' => 150, 'category' => 'Compactação', 'serials' => 4],
        ['sku' => 'GEN-5KVA', 'name' => 'Gerador 5 kVA', 'mode' => ControlMode::Serialized, 'price' => 280, 'category' => 'Energia', 'serials' => 5],
        ['sku' => 'GEN-10KVA', 'name' => 'Gerador 10 kVA', 'mode' => ControlMode::Serialized, 'price' => 420, 'category' => 'Energia', 'serials' => 4],
        ['sku' => 'ROMP-15KG', 'name' => 'Rompedor 15kg', 'mode' => ControlMode::Serialized, 'price' => 130, 'category' => 'Ferramentas', 'serials' => 6],
        ['sku' => 'MP-001', 'name' => 'Martelo pneumático', 'mode' => ControlMode::QuantityTracked, 'price' => 120, 'category' => 'Ferramentas'],
        ['sku' => 'VIB-CONC', 'name' => 'Vibrador de concreto', 'mode' => ControlMode::QuantityTracked, 'price' => 95, 'category' => 'Ferramentas'],
        ['sku' => 'CLIP-350', 'name' => 'Cortadora de piso 350mm', 'mode' => ControlMode::Serialized, 'price' => 200, 'category' => 'Ferramentas', 'serials' => 3],
        ['sku' => 'AND-M2', 'name' => 'Andaime tubo e coupler (m²)', 'mode' => ControlMode::QuantityTracked, 'price' => 12, 'category' => 'Andaimes'],
        ['sku' => 'AND-TORRE', 'name' => 'Torre de andaime 2m', 'mode' => ControlMode::QuantityTracked, 'price' => 45, 'category' => 'Andaimes'],
        ['sku' => 'ESC-3M', 'name' => 'Escora metálica 3m', 'mode' => ControlMode::QuantityTracked, 'price' => 8, 'category' => 'Escoramento'],
        ['sku' => 'ESC-4M', 'name' => 'Escora metálica 4m', 'mode' => ControlMode::QuantityTracked, 'price' => 10, 'category' => 'Escoramento'],
        ['sku' => 'FORM-M2', 'name' => 'Forma metálica (m²)', 'mode' => ControlMode::QuantityTracked, 'price' => 18, 'category' => 'Formas'],
        ['sku' => 'BOMBA-AGUA', 'name' => 'Bomba d\'água 2"', 'mode' => ControlMode::Serialized, 'price' => 160, 'category' => 'Bombeamento', 'serials' => 4],
        ['sku' => 'COMP-AR-10', 'name' => 'Compressor 10 pés', 'mode' => ControlMode::Serialized, 'price' => 140, 'category' => 'Ar comprimido', 'serials' => 4],
        ['sku' => 'PLAT-6M', 'name' => 'Plataforma tesoura 6m', 'mode' => ControlMode::Serialized, 'price' => 650, 'category' => 'Elevação', 'serials' => 3],
        ['sku' => 'PLAT-10M', 'name' => 'Plataforma tesoura 10m', 'mode' => ControlMode::Serialized, 'price' => 890, 'category' => 'Elevação', 'serials' => 2],
        ['sku' => 'LAV-PISO', 'name' => 'Lavadora de piso industrial', 'mode' => ControlMode::Serialized, 'price' => 320, 'category' => 'Limpeza', 'serials' => 3],
        ['sku' => 'FUR-IMP', 'name' => 'Furadeira de impacto', 'mode' => ControlMode::QuantityTracked, 'price' => 55, 'category' => 'Ferramentas'],
        ['sku' => 'LIX-180', 'name' => 'Lixadeira angular 180mm', 'mode' => ControlMode::QuantityTracked, 'price' => 48, 'category' => 'Ferramentas'],
        ['sku' => 'SERR-MARM', 'name' => 'Serra mármore', 'mode' => ControlMode::QuantityTracked, 'price' => 65, 'category' => 'Ferramentas'],
        ['sku' => 'BAL-200KG', 'name' => 'Balancim elétrico 200kg', 'mode' => ControlMode::Serialized, 'price' => 380, 'category' => 'Elevação', 'serials' => 2],
        ['sku' => 'MIST-ARG', 'name' => 'Misturador de argamassa', 'mode' => ControlMode::Serialized, 'price' => 190, 'category' => 'Betoneiras', 'serials' => 3],
        ['sku' => 'CARR-WHEEL', 'name' => 'Carrinho de mão reforçado', 'mode' => ControlMode::QuantityTracked, 'price' => 25, 'category' => 'Transporte interno'],
        ['sku' => 'PON-MOV', 'name' => 'Ponte rolante móvel 1t', 'mode' => ControlMode::Serialized, 'price' => 520, 'category' => 'Elevação', 'serials' => 2],
        ['sku' => 'CINTA-5T', 'name' => 'Cinta de içamento 5t', 'mode' => ControlMode::QuantityTracked, 'price' => 35, 'category' => 'Içamento'],
        ['sku' => 'TRILHO-6M', 'name' => 'Trilho de escora 6m', 'mode' => ControlMode::QuantityTracked, 'price' => 22, 'category' => 'Escoramento'],
        ['sku' => 'PAINEL-SOL', 'name' => 'Painel solar obra 400W', 'mode' => ControlMode::QuantityTracked, 'price' => 75, 'category' => 'Energia'],
    ];

    /** @var list<array{sku: string, name: string, price: float}> */
    private array $services = [
        ['sku' => 'SRV-MONT', 'name' => 'Montagem e instalação', 'price' => 250],
        ['sku' => 'SRV-ENT', 'name' => 'Entrega de equipamento', 'price' => 120],
        ['sku' => 'SRV-RET', 'name' => 'Retirada de equipamento', 'price' => 120],
        ['sku' => 'SRV-MONT-AND', 'name' => 'Montagem de andaime', 'price' => 350],
        ['sku' => 'SRV-MAN-PREV', 'name' => 'Manutenção preventiva', 'price' => 180],
        ['sku' => 'SRV-MAN-CORR', 'name' => 'Manutenção corretiva', 'price' => 220],
        ['sku' => 'SRV-OPER', 'name' => 'Operador de equipamento', 'price' => 400],
        ['sku' => 'SRV-LIM', 'name' => 'Limpeza de equipamento', 'price' => 90],
        ['sku' => 'SRV-VIST', 'name' => 'Vistoria técnica', 'price' => 150],
        ['sku' => 'SRV-FRET', 'name' => 'Frete especial', 'price' => 200],
        ['sku' => 'SRV-TROCA', 'name' => 'Troca de equipamento', 'price' => 160],
        ['sku' => 'SRV-INST-GEN', 'name' => 'Instalação de gerador', 'price' => 280],
        ['sku' => 'SRV-CALIB', 'name' => 'Calibração de compactador', 'price' => 130],
        ['sku' => 'SRV-CONS', 'name' => 'Consultoria de obra', 'price' => 300],
        ['sku' => 'SRV-EMER', 'name' => 'Atendimento emergencial', 'price' => 450],
        ['sku' => 'SRV-TRN', 'name' => 'Treinamento operacional', 'price' => 350],
        ['sku' => 'SRV-DESM-AND', 'name' => 'Desmontagem de andaime', 'price' => 280],
        ['sku' => 'SRV-ASS', 'name' => 'Assistência técnica', 'price' => 190],
        ['sku' => 'SRV-LOC-IM', 'name' => 'Locação imóvel canteiro', 'price' => 800],
        ['sku' => 'SRV-PROJ', 'name' => 'Projeto de escoramento', 'price' => 500],
    ];

    public function run(DemoConstructionRentalContext $context): void
    {
        $categories = [];
        $mainWarehouse = $context->warehouses->first();
        $stockService = app(StockService::class);
        $assetCounter = Asset::query()->count();
        $equipmentTypeId = AssetType::query()->where('key', 'equipment')->value('id');

        foreach ($this->catalog as $item) {
            $category = $categories[$item['category']] ??= ProductCategory::query()->firstOrCreate(
                ['name' => $item['category']],
                ['slug' => str($item['category'])->slug(), 'active' => true],
            );

            $product = Product::query()->firstOrCreate(
                ['sku' => $item['sku']],
                [
                    'name' => $item['name'],
                    'control_mode' => $item['mode'],
                    'category_id' => $category->id,
                    'sale_price' => $item['price'],
                    'status' => 'active',
                    'civil_construction' => true,
                    'pdv_enabled' => true,
                    'sale_enabled' => true,
                    'unit' => $item['mode'] === ControlMode::QuantityTracked ? 'UN' : 'DIA',
                ],
            );

            $product->update([
                'status' => 'active',
                'pdv_enabled' => true,
                'sale_enabled' => true,
            ]);

            $context->products->push($product);

            PriceTableItem::query()->firstOrCreate(
                ['price_table_id' => $context->priceTable->id, 'product_id' => $product->id],
                ['unit_price' => $item['price'], 'min_quantity' => 1],
            );

            if (isset($context->rentalPriceTable)) {
                $rentalItem = PriceTableItem::query()->firstOrCreate(
                    ['price_table_id' => $context->rentalPriceTable->id, 'product_id' => $product->id],
                    ['unit_price' => round($item['price'] * 0.35, 2), 'min_quantity' => 1],
                );

                foreach ([7 => 0.12, 15 => 0.22, 30 => 0.35] as $days => $multiplier) {
                    PriceTableItemPeriod::query()->firstOrCreate(
                        [
                            'price_table_item_id' => $rentalItem->id,
                            'up_to_days' => $days,
                        ],
                        ['unit_price' => round($item['price'] * $multiplier, 2)],
                    );
                }
            }

            if ($item['mode'] === ControlMode::Serialized && isset($item['serials'])) {
                for ($s = 1; $s <= $item['serials']; $s++) {
                    $serial = $item['sku'].'-'.str_pad((string) $s, 3, '0', STR_PAD_LEFT);
                    Asset::query()->firstOrCreate(
                        ['product_id' => $product->id, 'serial_number' => $serial],
                        [
                            'asset_type_id' => $equipmentTypeId,
                            'asset_tag' => 'PAT-'.str_pad((string) (++$assetCounter), 4, '0', STR_PAD_LEFT),
                            'status' => 'available',
                            'warehouse_id' => $mainWarehouse->id,
                            'branch_id' => $context->mainBranch->id,
                        ],
                    );
                }

                if ($mainWarehouse) {
                    $availableCount = Asset::query()
                        ->where('product_id', $product->id)
                        ->where('warehouse_id', $mainWarehouse->id)
                        ->where('status', 'available')
                        ->count();
                    $balance = $stockService->getBalance($product, $mainWarehouse);
                    $delta = $availableCount - (float) $balance->quantity;
                    if ($delta > 0) {
                        $stockService->adjust($product, $mainWarehouse, $delta, 'Saldo demo PDV — bens disponíveis');
                    }
                }
            }

            if ($item['mode'] === ControlMode::QuantityTracked && $mainWarehouse) {
                $targetQty = 20 + (crc32($item['sku']) % 80);
                $balance = $stockService->getBalance($product, $mainWarehouse);
                $delta = $targetQty - (float) $balance->quantity;
                if ($delta > 0) {
                    $stockService->adjust($product, $mainWarehouse, $delta, 'Saldo inicial demo Obra Fácil');
                }
            }
        }

        ProductVariant::query()->firstOrCreate(
            ['product_id' => Product::query()->where('sku', 'BET-400')->value('id'), 'sku' => 'BET-400-220V'],
            ['name' => '220V', 'sale_price' => 360.00, 'active' => true],
        );

        foreach ($this->services as $service) {
            $product = Product::query()->firstOrCreate(
                ['sku' => $service['sku']],
                [
                    'name' => $service['name'],
                    'control_mode' => ControlMode::Service,
                    'is_service' => true,
                    'sale_price' => $service['price'],
                    'status' => 'active',
                    'civil_construction' => true,
                ],
            );

            $context->services->push($product);

            PriceTableItem::query()->firstOrCreate(
                ['price_table_id' => $context->priceTable->id, 'product_id' => $product->id],
                ['unit_price' => $service['price'], 'min_quantity' => 1],
            );
        }

        $context->products = Product::query()
            ->where('is_service', false)
            ->whereIn('control_mode', [ControlMode::Serialized, ControlMode::QuantityTracked])
            ->get();
        $context->services = Product::query()->where('is_service', true)->get();
    }
}
