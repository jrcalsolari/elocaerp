<?php

namespace App\Services\Field;

use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldMobileQuotationService
{
    /**
     * @param  array{product_id: string, quantity: float, unit_price?: float, commercial_intent?: string}  $line
     */
    public function createForVisit(FieldTechnician $technician, FieldVisit $visit, array $line, ?string $title = null): CommercialDocument
    {
        if ($visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages(['field_visit_id' => ['Visita não pertence ao técnico.']]);
        }

        $product = Product::query()->findOrFail($line['product_id']);
        $qty = (float) $line['quantity'];
        $unit = (float) ($line['unit_price'] ?? 0);
        $total = round($qty * $unit, 2);

        return DB::transaction(function () use ($visit, $product, $qty, $unit, $total, $title, $line) {
            $parentId = $visit->commercial_document_id;
            $visit->loadMissing('serviceOrder:id,branch_id');
            $branchId = $visit->serviceOrder?->branch_id;

            $quotation = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::Quotation,
                'status' => 'draft',
                'number' => 'ORC-M'.now()->format('ymdHis'),
                'parent_id' => $parentId,
                'branch_id' => $branchId,
                'issue_date' => now()->toDateString(),
                'notes' => $title,
                'subtotal' => $total,
                'total' => $total,
            ]);

            $intent = CommercialItemIntent::tryFrom((string) ($line['commercial_intent'] ?? 'sale'))
                ?? CommercialItemIntent::Sale;

            CommercialDocumentItem::query()->create([
                'commercial_document_id' => $quotation->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => $total,
                'commercial_intent' => $intent,
            ]);

            return $quotation->load('items');
        });
    }
}
