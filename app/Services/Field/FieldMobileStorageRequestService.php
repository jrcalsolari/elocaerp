<?php

namespace App\Services\Field;

use App\Models\FieldStorageRequest;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

class FieldMobileStorageRequestService
{
    public function create(FieldTechnician $technician, array $data): FieldStorageRequest
    {
        $visit = null;
        if (! empty($data['field_visit_id'])) {
            $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
            if ($visit->responsible_technician_id !== $technician->id) {
                abort(403);
            }
        }

        Product::query()->findOrFail($data['product_id']);

        return FieldStorageRequest::query()->create([
            'field_technician_id' => $technician->id,
            'field_visit_id' => $visit?->id,
            'product_id' => $data['product_id'],
            'quantity' => (float) $data['quantity'],
            'status' => 'pending',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function deliver(FieldTechnician $technician, FieldStorageRequest $request): FieldStorageRequest
    {
        if ($request->field_technician_id !== $technician->id) {
            abort(403);
        }
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ['Requisição já foi atendida ou cancelada.'],
            ]);
        }

        $request->update([
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);

        return $request->fresh(['product:id,name,sku']);
    }
}
