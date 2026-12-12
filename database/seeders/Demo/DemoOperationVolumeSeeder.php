<?php

namespace Database\Seeders\Demo;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Operation\InspectionService;
use App\Services\Stock\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DemoOperationVolumeSeeder extends Seeder
{
    public function run(DemoConstructionRentalContext $context): void
    {
        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', ['active', 'partially_shipped', 'partially_returned', 'completed'])
            ->with('items')
            ->get();

        $inspectionService = app(InspectionService::class);
        $stockService = app(StockService::class);

        $shipmentTarget = 25;
        $shipmentCount = Shipment::query()->count();

        foreach ($rentals as $index => $rental) {
            if ($shipmentCount >= $shipmentTarget) {
                break;
            }

            $item = $rental->items->first();
            if (! $item?->product_id) {
                continue;
            }

            $product = Product::query()->find($item->product_id);
            $asset = $product?->control_mode?->value === 'serialized'
                ? Asset::query()->where('product_id', $product->id)->where('status', 'available')->first()
                : null;

            $warehouse = $context->warehouses[$index % $context->warehouses->count()];
            $carrier = $context->carriers[$index % max(1, $context->carriers->count())] ?? null;

            $shipment = Shipment::query()->create([
                'uuid' => (string) Str::uuid(),
                'origin_document_id' => $rental->id,
                'branch_id' => $rental->branch_id ?? $context->mainBranch->id,
                'warehouse_id' => $warehouse->id,
                'status' => $index % 3 === 0 ? 'draft' : 'completed',
                'scheduled_date' => now()->subDays($index % 15)->toDateString(),
                'occurred_at' => now()->subDays($index % 15),
            ]);
            $shipment->syncCarrier($carrier?->id);

            $shipment->items()->create([
                'product_id' => $item->product_id,
                'asset_id' => $asset?->id,
                'quantity' => $item->quantity ?? 1,
            ]);

            if ($asset) {
                $asset->update(['status' => AssetStatus::WithClient->value]);
            }

            $shipmentCount++;

            if ($index % 2 === 0 && ReturnEntry::query()->count() < 20) {
                $return = ReturnEntry::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'origin_document_id' => $rental->id,
                    'branch_id' => $rental->branch_id ?? $context->mainBranch->id,
                    'warehouse_id' => $warehouse->id,
                    'predecessor_id' => $shipment->id,
                    'status' => $index % 4 === 0 ? 'scheduled' : 'completed',
                    'occurred_at' => now()->subDays(max(1, ($index % 10))),
                ]);

                $return->items()->create([
                    'product_id' => $item->product_id,
                    'asset_id' => $asset?->id,
                    'quantity' => $item->quantity ?? 1,
                ]);

                if ($asset && $return->status === 'completed') {
                    $asset->update(['status' => 'available']);
                }

                if (Inspection::query()->count() < 20) {
                    $inspectionService->create([
                        'movement_id' => $return->id,
                        'asset_id' => $asset?->id,
                        'status' => $index % 3 === 0 ? 'pending' : 'approved',
                        'notes' => 'Vistoria retorno locação '.$rental->number,
                        'inspected_at' => now()->subDays($index % 8),
                    ]);
                }
            }

            if (Inspection::query()->count() < 20 && $index % 3 === 1) {
                $inspectionService->create([
                    'movement_id' => $shipment->id,
                    'asset_id' => $asset?->id,
                    'status' => 'approved',
                    'notes' => 'Vistoria pré-envio '.$rental->number,
                    'inspected_at' => now()->subDays($index % 5),
                ]);
            }
        }

        $this->seedAdditionalReturns($context, $rentals);

        $qtyProducts = Product::query()
            ->where('control_mode', 'quantity_tracked')
            ->limit(10)
            ->get();

        $fromWarehouse = $context->warehouses->first();
        $toWarehouse = $context->warehouses->skip(1)->first() ?? $fromWarehouse;

        foreach ($qtyProducts as $index => $product) {
            if ($fromWarehouse && $toWarehouse && $fromWarehouse->id !== $toWarehouse->id) {
                $balance = $stockService->getBalance($product, $fromWarehouse);
                if ((float) $balance->quantity >= 5) {
                    try {
                        $stockService->transfer($product, $fromWarehouse, $toWarehouse, 2 + ($index % 3), 'Transferência demo filiais');
                    } catch (\Throwable) {
                        //
                    }
                }
            }

            if ($index % 2 === 0) {
                try {
                    $stockService->adjust($product, $fromWarehouse, -1, 'Saída operacional demo');
                } catch (\Throwable) {
                    //
                }
            }
        }
    }

    /**
     * @param  Collection<int, CommercialDocument>  $rentals
     */
    private function seedAdditionalReturns(DemoConstructionRentalContext $context, $rentals): void
    {
        $target = 20;
        $index = ReturnEntry::query()->count();

        foreach ($rentals as $rental) {
            if ($index >= $target) {
                break;
            }

            $item = $rental->items->first();
            if (! $item?->product_id) {
                continue;
            }

            $warehouse = $context->warehouses->first();
            $return = ReturnEntry::query()->create([
                'uuid' => (string) Str::uuid(),
                'origin_document_id' => $rental->id,
                'branch_id' => $rental->branch_id ?? $context->mainBranch->id,
                'warehouse_id' => $warehouse->id,
                'status' => $index % 2 === 0 ? 'scheduled' : 'completed',
                'occurred_at' => now()->subDays($index % 12),
            ]);

            $return->items()->create([
                'product_id' => $item->product_id,
                'quantity' => $item->quantity ?? 1,
            ]);

            $index++;
        }
    }
}
