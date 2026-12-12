<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->boolean('affects_stock')->default(false)->after('is_active')
                ->comment('Indica se o status altera saldo de estoque');
            $table->boolean('affects_financial')->default(false)->after('affects_stock')
                ->comment('Indica se o status gera ou bloqueia movimentação financeira');
            $table->boolean('blocks_editing')->default(false)->after('affects_financial')
                ->comment('Indica se o status impede edição do registro');
        });
    }

    public function down(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->dropColumn(['affects_stock', 'affects_financial', 'blocks_editing']);
        });
    }
};
