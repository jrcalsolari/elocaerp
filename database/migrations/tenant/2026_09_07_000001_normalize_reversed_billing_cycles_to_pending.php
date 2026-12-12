<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Estorno de faturamento (RN-FAT-46) devolve o ciclo a pending — não usa mais status "reversed".
 * Normaliza ciclos legados que ficaram "travados" após estorno.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('billing_cycles')
            ->where('status', 'reversed')
            ->update(['status' => 'pending']);
    }

    public function down(): void
    {
        // Irreversível com segurança: não reintroduz "reversed".
    }
};
