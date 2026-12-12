<?php

namespace App\Services\Field;

use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocumentItem;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FieldMobileOrderLineService
{
    public function assertTechnicianOwnsVisit(?FieldTechnician $technician, FieldVisit $visit): void
    {
        if ($technician === null || $visit->responsible_technician_id !== $technician->id) {
            abort(403);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function upsert(?FieldTechnician $technician, array $payload): array
    {
        $validated = validator($payload, [
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'commercial_intent' => ['required', Rule::in(['sale', 'service', 'rental'])],
            'quantity' => ['required', 'numeric', 'min:0.0001', 'max:99999'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'line_id' => ['nullable', 'uuid'],
        ])->validate();

        $visit = FieldVisit::query()->findOrFail($validated['field_visit_id']);
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $documentId = $visit->commercial_document_id;
        if ($documentId === null) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Visita sem ordem de serviço vinculada.'],
            ]);
        }

        $qty = (float) $validated['quantity'];
        $unit = (float) ($validated['unit_price'] ?? 0);
        $total = round($qty * $unit, 2);

        if (! empty($validated['line_id'])) {
            $item = CommercialDocumentItem::query()
                ->where('commercial_document_id', $documentId)
                ->where('id', $validated['line_id'])
                ->firstOrFail();
            $item->update([
                'product_id' => $validated['product_id'],
                'commercial_intent' => CommercialItemIntent::from($validated['commercial_intent']),
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => $total,
            ]);
        } else {
            $item = CommercialDocumentItem::query()->create([
                'commercial_document_id' => $documentId,
                'product_id' => $validated['product_id'],
                'commercial_intent' => CommercialItemIntent::from($validated['commercial_intent']),
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => $total,
                'sort_order' => (int) CommercialDocumentItem::query()->where('commercial_document_id', $documentId)->max('sort_order') + 1,
            ]);
        }

        return [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'commercial_intent' => $item->commercial_intent?->value ?? $item->commercial_intent,
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'total' => (float) $item->total,
        ];
    }

    public function delete(?FieldTechnician $technician, FieldVisit $visit, string $lineId): void
    {
        $this->assertTechnicianOwnsVisit($technician, $visit);

        $documentId = $visit->commercial_document_id;
        if ($documentId === null) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Visita sem ordem de serviço vinculada.'],
            ]);
        }

        CommercialDocumentItem::query()
            ->where('commercial_document_id', $documentId)
            ->where('id', $lineId)
            ->delete();
    }
}
