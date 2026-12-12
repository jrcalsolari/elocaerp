<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_projects', function (Blueprint $table) {
            $table->json('fiscal_analysis_report')->nullable()->after('rental_confirmed')
                ->comment('Última análise fiscal do Ativador: status, findings, estatísticas e resumo do agente');
        });

        if (Schema::hasTable('activation_proposals') && Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE activation_proposals MODIFY kind VARCHAR(30) NOT NULL COMMENT 'Tipo da proposta: partner, product, operation_nature, financial_title, commercial_document, tax_group_create, tax_group_rules, product_tax_group ou fiscal_finding'");
        }
    }

    public function down(): void
    {
        Schema::table('activation_projects', function (Blueprint $table) {
            $table->dropColumn('fiscal_analysis_report');
        });

        if (Schema::hasTable('activation_proposals') && Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE activation_proposals MODIFY kind VARCHAR(30) NOT NULL COMMENT 'Tipo da proposta: partner, product ou operation_nature'");
        }
    }
};
