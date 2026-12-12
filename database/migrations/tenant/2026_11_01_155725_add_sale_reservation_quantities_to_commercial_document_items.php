<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('commercial_document_items', function (Blueprint $table) {
            $table->decimal('reserved_quantity', 15, 4)->default(0)->after('quantity')
                ->comment('Quantidade reservada no depósito do pedido de venda para este item');
            $table->decimal('shortage_quantity', 15, 4)->default(0)->after('reserved_quantity')
                ->comment('Quantidade pedida sem estoque disponível no momento da reserva');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('commercial_document_items', function (Blueprint $table) {
            $table->dropColumn(['reserved_quantity', 'shortage_quantity']);
        });
    }
};
