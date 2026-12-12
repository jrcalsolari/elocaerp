<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldStorageRequest;
use App\Services\Field\FieldMobileStorageRequestService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldMobileStorageRequestApiController extends Controller
{
    public function index(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['data' => []]);
        }

        $rows = FieldStorageRequest::query()
            ->with('product:id,name,sku')
            ->where('field_technician_id', $technician->id)
            ->orderByDesc('created_at')
            ->limit(80)
            ->get()
            ->map(fn (FieldStorageRequest $r) => $this->row($r));

        return response()->json(['data' => $rows]);
    }

    public function store(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldMobileStorageRequestService $service,
    ): JsonResponse {
        $this->authorize('field.visits.update');
        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $data = $request->validate([
            'field_visit_id' => ['nullable', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $row = $service->create($technician, $data);

        return response()->json(['data' => $this->row($row->load('product:id,name,sku'))], 201);
    }

    public function deliver(
        FieldStorageRequest $fieldStorageRequest,
        FieldTechnicianResolver $technicians,
        FieldMobileStorageRequestService $service,
    ): JsonResponse {
        $this->authorize('field.visits.update');
        $technician = $technicians->forUser(request()->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $row = $service->deliver($technician, $fieldStorageRequest);

        return response()->json(['data' => $this->row($row)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(FieldStorageRequest $r): array
    {
        return [
            'id' => $r->id,
            'field_visit_id' => $r->field_visit_id,
            'product_id' => $r->product_id,
            'product_name' => $r->product?->name,
            'quantity' => (float) $r->quantity,
            'status' => $r->status,
            'notes' => $r->notes,
            'delivered_at' => $r->delivered_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
