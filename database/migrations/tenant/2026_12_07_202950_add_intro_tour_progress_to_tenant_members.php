<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_members', function (Blueprint $table) {
            $table->unsignedSmallInteger('intro_tour_index')->default(0)
                ->comment('Quantas apresentações obrigatórias (Construtor, Central de Agentes, Implantação) o usuário já concluiu');
            $table->timestamp('intro_tour_completed_at')->nullable()
                ->comment('Quando o usuário concluiu a apresentação de boas-vindas dos recursos de IA; nulo = administrador ainda não viu');
        });

        /** Quem já usa o sistema não deve receber a apresentação de surpresa: só administradores novos a partir daqui. */
        DB::table('tenant_members')->update(['intro_tour_completed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('tenant_members', function (Blueprint $table) {
            $table->dropColumn(['intro_tour_index', 'intro_tour_completed_at']);
        });
    }
};
