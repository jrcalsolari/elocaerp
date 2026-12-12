<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\CommercialDocumentItem;
use App\Models\FieldVisit;
use App\Services\Field\FieldMobileOrderLineService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileOrderLineApiController extends Controller
{
    public function index(Request $request, FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $this->assertOwnsVisit($request, $technicians, $fieldVisit);

        $fieldVisit->load(['serviceOrder.items.product:id,name,sku,is_service']);

        $items = $fieldVisit->serviceOrder?->items ?? collect();

        return response()->json([
            'data' => $items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'commercial_intent' => $item->commercial_intent?->value ?? $item->commercial_intent,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
            ])->values(),
        ]);
    }

    public function store(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
        FieldMobileOrderLineService $lines,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $technician = $technicians->forUser($request->user());
        $payload = array_merge($request->all(), ['field_visit_id' => $fieldVisit->id]);
        $item = $lines->upsert($technician, $payload);

        return response()->json(['data' => $item], 201);
    }

    public function destroy(
        Request $request,
        FieldVisit $fieldVisit,
        CommercialDocumentItem $orderLine,
        FieldTechnicianResolver $technicians,
        FieldMobileOrderLineService $lines,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $technician = $technicians->forUser($request->user());
        if ($fieldVisit->commercial_document_id !== $orderLine->commercial_document_id) {
            abort(404);
        }

        $lines->delete($technician, $fieldVisit, $orderLine->id);

        return response()->json(['deleted' => true]);
    }

    private function assertOwnsVisit(Request $request, FieldTechnicianResolver $technicians, FieldVisit $visit): void
    {
        $technician = $technicians->forUser($request->user());
        if ($technician === null || $visit->responsible_technician_id !== $technician->id) {
            abort(403);
        }
    }
}
