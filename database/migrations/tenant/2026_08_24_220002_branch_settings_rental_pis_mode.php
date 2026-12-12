<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'settings')) {
                $table->json('settings')->nullable()->after('rental_billing_mode')
                    ->comment('Configurações operacionais e fiscais da filial em JSON');
            }
            if (! Schema::hasColumn('branches', 'rental_pis_mode')) {
                $table->string('rental_pis_mode', 20)->default('non_cumulative')->after('rental_iss_policy')
                    ->comment('Regime PIS/COFINS em locações. Enum: cumulative=Cumulativo; non_cumulative=Não cumulativo');
            }
        });

        Schema::table('commercial_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('commercial_documents', 'coproperty_cib')) {
                $table->string('coproperty_cib', 30)->nullable()->after('commitment_number')
                    ->comment('CIB — Cadastro Imobiliário Brasileiro para copropriedade em locação de imóveis');
            }
        });
    }

    public function down(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            if (Schema::hasColumn('commercial_documents', 'coproperty_cib')) {
                $table->dropColumn('coproperty_cib');
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            if (Schema::hasColumn('branches', 'rental_pis_mode')) {
                $table->dropColumn('rental_pis_mode');
            }
            if (Schema::hasColumn('branches', 'settings')) {
                $table->dropColumn('settings');
            }
        });
    }
};
