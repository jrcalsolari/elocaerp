<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_group_icms_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_group_icms_rules', 'difal_bc_mode')) {
                $table->string('difal_bc_mode', 10)->default('unica')->after('interstate_rate_percent')
                    ->comment('Modo de base de cálculo do DIFAL. Enum: unica=Base única; dupla=Base dupla');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tax_group_icms_rules', function (Blueprint $table) {
            if (Schema::hasColumn('tax_group_icms_rules', 'difal_bc_mode')) {
                $table->dropColumn('difal_bc_mode');
            }
        });
    }
};
