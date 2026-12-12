<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inclui a diferença de reajuste (faturada pelo preço antigo depois da data do reajuste) entre as naturezas de cobrança.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->string('charge_kind', 40)->nullable()->comment(
                'Natureza especial da cobrança. Valores: late_return_penalty=multa por atraso na devolução; early_termination_penalty=multa rescisória; '
                .'adjustment_difference=diferença de reajuste faturada pelo preço antigo. Nulo = cobrança comum'
            )->change();
        });
    }

    public function down(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->string('charge_kind', 40)->nullable()->comment(
                'Natureza especial da cobrança. Valores: late_return_penalty=multa por atraso na devolução; early_termination_penalty=multa rescisória. Nulo = cobrança comum'
            )->change();
        });
    }
};
