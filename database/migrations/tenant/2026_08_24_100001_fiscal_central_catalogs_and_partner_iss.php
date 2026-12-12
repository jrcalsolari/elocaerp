<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            if (! Schema::hasColumn('partners', 'withholds_iss')) {
                $table->boolean('withholds_iss')->default(false)->after('ind_final')
                    ->comment('Retém ISS na fonte em operações de serviço');
            }
        });

        Schema::table('tax_group_ibs_cbs_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_group_ibs_cbs_rules', 'c_cred_pres')) {
                $table->string('c_cred_pres', 10)->nullable()->after('class_trib_reg')
                    ->comment('Código de crédito presumido IBS/CBS quando aplicável');
            }
        });

        foreach (['fiscal_class_trib', 'fiscal_cst_ibs_cbs', 'fiscal_rate_calendar'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        Schema::table('tax_group_ibs_cbs_rules', function (Blueprint $table) {
            if (Schema::hasColumn('tax_group_ibs_cbs_rules', 'c_cred_pres')) {
                $table->dropColumn('c_cred_pres');
            }
        });

        Schema::table('partners', function (Blueprint $table) {
            if (Schema::hasColumn('partners', 'withholds_iss')) {
                $table->dropColumn('withholds_iss');
            }
        });
    }
};
