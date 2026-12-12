<?php

use App\Enums\CommercialDocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Migra dados legados (operational_* / inspections) para commercial_documents quando existirem.
 * Instalações fresh já nascem com o schema unificado nas migrations base.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operational_movements')) {
            return;
        }

        $this->ensureCommercialColumns();

        $this->migrateCommitments();
        $this->migrateMovements();
        $this->migrateInspections();
        $this->repointChildForeignKeys();
        $this->updateStockMovementMorphs();

        Schema::dropIfExists('operational_movement_items');
        Schema::dropIfExists('operational_movements');
        Schema::dropIfExists('operational_commitments');
        Schema::dropIfExists('inspections');
    }

    private function ensureCommercialColumns(): void
    {
        // Colunas já presentes em fresh install via create_commercial — noop quando existirem.
    }

    private function migrateCommitments(): void
    {
        if (! Schema::hasTable('operational_commitments')) {
            return;
        }

        foreach (DB::table('operational_commitments')->cursor() as $row) {
            DB::table('commercial_documents')->insert([
                'id' => $row->id,
                'uuid' => $row->uuid ?? (string) Str::uuid(),
                'type' => CommercialDocumentType::Reservation->value,
                'status' => $row->status,
                'origin_document_id' => $row->commercial_document_id,
                'asset_id' => $row->asset_id,
                'reservation_product_id' => $row->product_id,
                'commitment_type' => $row->commitment_type,
                'availability_type' => $row->availability_type,
                'start_date' => $row->start_date,
                'end_date' => $row->end_date,
                'operational_quantity' => $row->quantity,
                'subtotal' => 0,
                'discount' => 0,
                'freight_amount' => 0,
                'total' => 0,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);

            if ($row->product_id) {
                DB::table('commercial_document_items')->insert([
                    'id' => (string) Str::uuid(),
                    'commercial_document_id' => $row->id,
                    'product_id' => $row->product_id,
                    'asset_id' => $row->asset_id,
                    'quantity' => $row->quantity,
                    'unit_price' => 0,
                    'discount' => 0,
                    'total' => 0,
                    'sort_order' => 0,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }
    }

    private function migrateMovements(): void
    {
        foreach (DB::table('operational_movements')->orderBy('created_at')->cursor() as $row) {
            $type = $row->type === 'return'
                ? CommercialDocumentType::RentalReturn->value
                : CommercialDocumentType::Shipment->value;

            DB::table('commercial_documents')->insert([
                'id' => $row->id,
                'uuid' => $row->uuid,
                'type' => $type,
                'status' => $row->status,
                'origin_document_id' => $row->commercial_document_id,
                'predecessor_id' => $row->parent_id,
                'branch_id' => $row->branch_id,
                'warehouse_id' => $row->warehouse_id,
                'scheduled_date' => $row->scheduled_date,
                'occurred_at' => $row->occurred_at,
                'notes' => $row->notes,
                'subtotal' => 0,
                'discount' => 0,
                'freight_amount' => 0,
                'total' => 0,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'deleted_at' => $row->deleted_at,
            ]);

            if ($row->carrier_id) {
                DB::table('commercial_document_parties')->insert([
                    'id' => (string) Str::uuid(),
                    'commercial_document_id' => $row->id,
                    'partner_id' => $row->carrier_id,
                    'role' => 'carrier',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $items = DB::table('operational_movement_items')->where('movement_id', $row->id)->get();
            foreach ($items as $item) {
                DB::table('commercial_document_items')->insert([
                    'id' => $item->id,
                    'commercial_document_id' => $row->id,
                    'product_id' => $item->product_id,
                    'asset_id' => $item->asset_id,
                    'quantity' => $item->quantity,
                    'condition' => $item->condition,
                    'unit_price' => 0,
                    'discount' => 0,
                    'total' => 0,
                    'sort_order' => 0,
                    'created_at' => $item->created_at,
                    'updated_at' => $item->updated_at,
                ]);
            }
        }
    }

    private function migrateInspections(): void
    {
        if (! Schema::hasTable('inspections')) {
            return;
        }

        foreach (DB::table('inspections')->cursor() as $row) {
            DB::table('commercial_documents')->insert([
                'id' => $row->id,
                'uuid' => $row->uuid,
                'type' => CommercialDocumentType::Inspection->value,
                'status' => $row->status,
                'predecessor_id' => $row->movement_id,
                'asset_id' => $row->asset_id,
                'inspector_id' => $row->inspector_id,
                'occurred_at' => $row->inspected_at,
                'notes' => $row->notes,
                'subtotal' => 0,
                'discount' => 0,
                'freight_amount' => 0,
                'total' => 0,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }

    private function repointChildForeignKeys(): void
    {
        // inspection_checklists / damages / maintenances já apontam inspection_id — ids preservados.
    }

    private function updateStockMovementMorphs(): void
    {
        DB::table('stock_movements')
            ->where('reference_type', 'like', '%OperationalMovement%')
            ->orderBy('id')
            ->each(function ($movement) {
                $doc = DB::table('commercial_documents')->where('id', $movement->reference_id)->first();
                if ($doc === null) {
                    return;
                }

                $class = $doc->type === CommercialDocumentType::RentalReturn->value
                    ? 'App\\Models\\ReturnEntry'
                    : 'App\\Models\\Shipment';

                DB::table('stock_movements')->where('id', $movement->id)->update([
                    'reference_type' => $class,
                ]);
            });
    }

    public function down(): void
    {
        // Irreversível — restaurar exige backup.
    }
};
