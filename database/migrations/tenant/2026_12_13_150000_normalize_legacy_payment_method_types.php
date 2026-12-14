<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * QA2-X-008: o seed e o bootstrap gravavam `boleto`, mas a validação e o formulário só conhecem `bank_slip`
 * (App\Enums\PaymentMethodType). Normaliza o valor legado; `other` já é um tipo válido do enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('payment_methods')
            ->where('type', 'boleto')
            ->update(['type' => 'bank_slip', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Correção de dados: `bank_slip` é o valor canônico; não há estado anterior a restaurar.
    }
};
