<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->boolean('show_in_listing')->default(true)->after('blocks_editing')
                ->comment('Exibir registros nesta situação na listagem padrão (financeiro)');
        });
    }

    public function down(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->dropColumn('show_in_listing');
        });
    }
};
