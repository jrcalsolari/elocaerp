<?php

namespace App\Support\Commercial;

use App\Models\CommercialDocument;

final class CommercialDocumentDuplicatePayload
{
    /**
     * Dados de overlay create pré-preenchido — sem id (store, não update).
     *
     * @return array<string, mixed>
     */
    public static function from(CommercialDocument $document): array
    {
        $document->loadMissing(['items.product:id,name,is_service,sale_price,rental_enabled,sale_enabled', 'parties.partner:id,name']);

        return [
            'branch_id' => $document->branch_id,
            'warehouse_id' => $document->warehouse_id,
            'price_table_id' => $document->price_table_id,
            'sales_channel_id' => $document->sales_channel_id,
            'issue_date' => $document->issue_date?->toDateString(),
            'valid_until' => $document->valid_until?->toDateString(),
            'start_date' => $document->start_date?->toDateString(),
            'end_date' => $document->end_date?->toDateString(),
            'discount' => $document->discount,
            'freight_amount' => $document->freight_amount,
            'notes' => $document->notes,
            /** O histórico de reajustes é do contrato original: na cópia geraria diferença de reajuste inexistente. */
            'metadata' => array_diff_key($document->metadata ?? [], ['adjustments' => true]),
            'commitment_number' => $document->commitment_number,
            'public_process_number' => $document->public_process_number,
            'public_contract_number' => $document->public_contract_number,
            'purchase_order_number' => $document->purchase_order_number,
            'coproperty_cib' => $document->coproperty_cib,
            'labor_assignment' => $document->labor_assignment,
            'presencial_dispensa_licitacao' => $document->presencial_dispensa_licitacao,
            'adjustment_index' => $document->adjustment_index,
            'adjustment_percent' => $document->adjustment_percent,
            'adjustment_frequency_months' => $document->adjustment_frequency_months,
            /** Sem data-base: o contrato novo conta o reajuste a partir do próprio início. */
            'adjustment_base_date' => null,
            'early_termination_penalty_percent' => $document->early_termination_penalty_percent,
            'late_return_daily_fee' => $document->late_return_daily_fee,
            'items' => $document->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'description' => $item->description ?? $item->product?->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'commercial_intent' => $item->commercial_intent?->value ?? $item->commercial_intent,
                'product' => $item->product ? [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'is_service' => $item->product->is_service,
                    'rental_enabled' => $item->product->rental_enabled,
                    'sale_enabled' => $item->product->sale_enabled,
                    'sale_price' => $item->product->sale_price,
                ] : null,
            ])->values()->all(),
            'parties' => $document->parties->map(fn ($party) => [
                'role' => $party->role,
                'partner_id' => $party->partner_id,
                'partner' => $party->partner ? [
                    'id' => $party->partner->id,
                    'name' => $party->partner->name,
                ] : null,
            ])->values()->all(),
        ];
    }
}
