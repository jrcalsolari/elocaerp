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
            $table->string('fiscal_review_status', 20)->default('pending')->after('fiscal_analysis_report')
                ->comment('Ciclo da revisão fiscal: pending, scheduled, running, completed, failed ou waived');
            $table->timestamp('fiscal_review_completed_at')->nullable()->after('fiscal_review_status')
                ->comment('Momento em que a última análise fiscal concluiu com sucesso');
            $table->timestamp('fiscal_review_waived_at')->nullable()->after('fiscal_review_completed_at')
                ->comment('Momento em que a análise fiscal foi dispensada manualmente');
            $table->uuid('fiscal_review_waived_by')->nullable()->after('fiscal_review_waived_at')
                ->comment('Usuário que dispensou a análise fiscal');
        });

        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->string('review_state', 20)->default('ready')->after('status')
                ->comment('Fila de revisão: draft aguarda análise fiscal; ready liberada na aba Propostas');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("UPDATE activation_projects SET fiscal_review_status = 'completed', fiscal_review_completed_at = updated_at WHERE JSON_UNQUOTE(JSON_EXTRACT(fiscal_analysis_report, '$.status')) = 'completed'");
        }
    }

    public function down(): void
    {
        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->dropColumn('review_state');
        });

        Schema::table('activation_projects', function (Blueprint $table) {
            $table->dropColumn([
                'fiscal_review_status',
                'fiscal_review_completed_at',
                'fiscal_review_waived_at',
                'fiscal_review_waived_by',
            ]);
        });
    }
};
