<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reservas de contratos já encerrados ficavam ativas e seguiam ocupando a disponibilidade.
 * Concluídas acompanham o contrato concluído; canceladas acompanham o contrato cancelado/estornado.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['completed' => ['completed'], 'cancelled' => ['cancelled', 'reversed']] as $commitmentStatus => $originStatuses) {
            $originIds = DB::table('commercial_documents')
                ->where('type', 'rental')
                ->whereIn('status', $originStatuses)
                ->pluck('id');

            foreach ($originIds->chunk(500) as $chunk) {
                DB::table('commercial_documents')
                    ->where('type', 'reservation')
                    ->where('status', 'active')
                    ->whereIn('origin_document_id', $chunk->all())
                    ->update(['status' => $commitmentStatus, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Correção de dados: não há estado anterior a restaurar.
    }
};
