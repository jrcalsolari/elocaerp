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
            $table->string('implantation_phase', 30)->default('collecting')->after('status')
                ->comment('Fase da jornada 1–6: collecting, diagnostic, proposals, confirmation, imported, failed');
            $table->json('long_running_task')->nullable()->after('fiscal_analysis_report')
                ->comment('Última tarefa longa com done/total para recuperar barra após reload');
            $table->timestamp('import_committed_at')->nullable()->after('long_running_task')
                ->comment('Data do commit em lote na aba Confirmação');
        });

        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->string('decision', 20)->nullable()->after('review_state')
                ->comment('Decisão staging: pending, accepted, rejected, committed, commit_failed');
        });

        if (Schema::hasTable('branches')) {
            Schema::table('branches', function (Blueprint $table) {
                if (! Schema::hasColumn('branches', 'record_origin')) {
                    $table->string('record_origin', 40)->nullable()->after('active')
                        ->comment('Origem histórica. activation_import marca filial criada no Implanter.');
                }
            });
        }

        if (Schema::hasTable('warehouses')) {
            Schema::table('warehouses', function (Blueprint $table) {
                if (! Schema::hasColumn('warehouses', 'record_origin')) {
                    $table->string('record_origin', 40)->nullable()->after('active')
                        ->comment('Origem histórica. activation_import marca depósito criado no Implanter.');
                }
            });
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE activation_proposals MODIFY kind VARCHAR(40) NOT NULL COMMENT 'Tipo da proposta incluindo branch, warehouse, product_supplier, payment_method'");
        }
    }

    public function down(): void
    {
        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->dropColumn('decision');
        });

        Schema::table('activation_projects', function (Blueprint $table) {
            $table->dropColumn(['implantation_phase', 'long_running_task', 'import_committed_at']);
        });

        if (Schema::hasTable('branches') && Schema::hasColumn('branches', 'record_origin')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('record_origin');
            });
        }

        if (Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'record_origin')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropColumn('record_origin');
            });
        }
    }
};
