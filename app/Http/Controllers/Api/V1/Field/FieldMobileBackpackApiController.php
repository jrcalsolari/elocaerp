<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\StockBalance;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileBackpackApiController extends Controller
{
    public function index(Request $request, FieldTechnicianResolver $technicians, FieldModuleRegistry $modules): JsonResponse
    {
        $this->authorize('field.visits.view');

        if (! $modules->isEnabled('stock')) {
            return response()->json([
                'warehouse_id' => null,
                'warehouse_name' => null,
                'data' => [],
                'message' => 'Módulo de estoque desabilitado para Field.',
            ]);
        }

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json([
                'warehouse_id' => null,
                'warehouse_name' => null,
                'data' => [],
            ]);
        }

        $technician->load('backpack:id,name,field_technician_id,is_field_backpack');
        $warehouse = $technician->backpack;
        if ($warehouse === null) {
            return response()->json([
                'warehouse_id' => null,
                'warehouse_name' => null,
                'data' => [],
            ]);
        }

        $rows = StockBalance::query()
            ->with('product:id,name,sku,unit,field_catalog')
            ->where('warehouse_id', $warehouse->id)
            ->whereHas('product', fn ($query) => $query->where('field_catalog', true))
            ->orderBy('product_id')
            ->get()
            ->map(function (StockBalance $balance) {
                $product = $balance->product;

                return [
                    'product_id' => $balance->product_id,
                    'name' => $product?->name,
                    'sku' => $product?->sku,
                    'unit' => $product?->unit,
                    'quantity' => (float) $balance->quantity,
                    'reserved_quantity' => (float) $balance->reserved_quantity,
                    'available' => $balance->available,
                ];
            })
            ->filter(fn (array $row) => $row['available'] > 0 || $row['quantity'] > 0)
            ->values();

        return response()->json([
            'warehouse_id' => $warehouse->id,
            'warehouse_name' => $warehouse->name,
            'data' => $rows,
        ]);
    }
}
