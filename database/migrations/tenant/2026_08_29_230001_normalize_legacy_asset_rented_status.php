<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('assets')
            ->where('status', 'rented')
            ->update(['status' => 'with_client']);
    }

    public function down(): void
    {
        // Não reverte — status legado inválido no domínio atual.
    }
};
