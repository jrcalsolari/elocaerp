<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldVisit;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Field\FieldMobileBackpackConsumeService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldMobileStorageApiController extends Controller
{
    public function consume(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldMobileBackpackConsumeService $consume,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $product = Product::query()->findOrFail($data['product_id']);

        $movement = $consume->consume(
            $technician,
            $visit,
            $product,
            (float) $data['quantity'],
            $request->user()?->id,
        );

        return response()->json(['id' => $movement->id], 201);
    }

    public function movements(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['data' => []]);
        }

        $technician->load('backpack');
        $warehouseId = $technician->backpack?->id;
        if ($warehouseId === null) {
            return response()->json(['data' => []]);
        }

        $rows = StockMovement::query()
            ->with('product:id,name,sku')
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'product_name' => $m->product?->name,
                'quantity' => (float) $m->quantity,
                'type' => $m->type?->value ?? $m->type,
                'notes' => $m->notes,
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }
}
