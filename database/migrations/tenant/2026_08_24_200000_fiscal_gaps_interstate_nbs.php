<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_group_icms_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_group_icms_rules', 'interstate_rate_percent')) {
                $table->decimal('interstate_rate_percent', 8, 4)->nullable()->after('fcp_st_rate')
                    ->comment('Alíquota ICMS interestadual para operações com consumidor final (%)');
            }
        });

        if (Schema::hasColumn('tax_group_icms_rules', 'interstate_sharing')) {
            Schema::table('tax_group_icms_rules', function (Blueprint $table) {
                $table->dropColumn('interstate_sharing');
            });
        }

        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'address')) {
                $table->json('address')->nullable()->after('ibge_code')
                    ->comment('Endereço fiscal estruturado da filial em JSON');
            }
        });

        Schema::table('service_activities', function (Blueprint $table) {
            if (! Schema::hasColumn('service_activities', 'tp_imunidade')) {
                $table->string('tp_imunidade', 2)->nullable()->after('iss_exigibility')
                    ->comment('Tipo de imunidade ISS (NFSe). Enum: 0=Imunidade; 1=Patrimônio; 2=Templos; 3=Partidos; 4=Livros; 5=Fonogramas');
            }
            if (! Schema::hasColumn('service_activities', 'n_processo')) {
                $table->string('n_processo', 30)->nullable()->after('tp_imunidade')
                    ->comment('Número do processo judicial ou administrativo de suspensão/imunidade');
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_activities', function (Blueprint $table) {
            if (Schema::hasColumn('service_activities', 'n_processo')) {
                $table->dropColumn('n_processo');
            }
            if (Schema::hasColumn('service_activities', 'tp_imunidade')) {
                $table->dropColumn('tp_imunidade');
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            if (Schema::hasColumn('branches', 'address')) {
                $table->dropColumn('address');
            }
        });

        Schema::table('tax_group_icms_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_group_icms_rules', 'interstate_sharing')) {
                $table->boolean('interstate_sharing')->default(false)
                    ->comment('Legado: partilha ICMS interestadual (substituído por interstate_rate_percent)');
            }
            if (Schema::hasColumn('tax_group_icms_rules', 'interstate_rate_percent')) {
                $table->dropColumn('interstate_rate_percent');
            }
        });
    }
};
