<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RN-UNQ-COM-01: o nome da tabela de preço é único só entre as não excluídas.
 * Coluna gerada (nula quando excluída) recebe o índice único no lugar de `name`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropUnique('price_tables_name_unique');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->string('active_name_key')->nullable()
                ->virtualAs('(CASE WHEN deleted_at IS NULL THEN name ELSE NULL END)')
                ->comment('Chave de unicidade do nome: igual ao nome enquanto a tabela não foi excluída; nula depois da exclusão (coluna gerada)');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->unique('active_name_key', 'price_tables_active_name_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropUnique('price_tables_active_name_key_unique');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropColumn('active_name_key');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->unique('name', 'price_tables_name_unique');
        });
    }
};
