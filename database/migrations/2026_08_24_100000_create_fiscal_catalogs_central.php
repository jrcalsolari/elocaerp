<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('fiscal_cst_ibs_cbs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 3)->unique();
            $table->string('description');
            $table->boolean('exige_tributacao')->default(false);
            $table->boolean('reducao_bc')->default(false);
            $table->boolean('reducao_aliquota')->default(false);
            $table->boolean('transferencia_credito')->default(false);
            $table->boolean('diferimento')->default(false);
            $table->boolean('monofasica')->default(false);
            $table->boolean('credito_presumido_ibs_zfm')->default(false);
            $table->boolean('ajuste_competencia')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::connection('central')->create('fiscal_class_trib', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 6)->unique();
            $table->string('cst_code', 3)->index();
            $table->string('description');
            $table->string('lc214_article', 20)->nullable();
            $table->decimal('ibs_reduction_percent', 8, 4)->nullable();
            $table->decimal('cbs_reduction_percent', 8, 4)->nullable();
            $table->unsignedTinyInteger('tipo_aliquota')->nullable();
            $table->boolean('exige_tributacao_regular')->default(false);
            $table->boolean('permite_credito_presumido')->default(false);
            $table->boolean('estorno_credito')->default(false);
            $table->boolean('ind_nfe')->default(false);
            $table->boolean('ind_nfce')->default(false);
            $table->boolean('ind_nfse')->default(false);
            $table->json('indicators')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::connection('central')->create('fiscal_cred_pres', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 10)->unique();
            $table->string('description');
            $table->boolean('ind_deduz_cred_pres')->default(false);
            $table->boolean('ind_g_cbs_cred_pres')->default(false);
            $table->boolean('ind_g_ibs_cred_pres')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::connection('central')->create('fiscal_rate_calendar', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('year')->unique();
            $table->decimal('cbs_rate', 8, 4);
            $table->decimal('ibs_state_rate', 8, 4);
            $table->decimal('ibs_municipal_rate', 8, 4)->default(0);
            $table->decimal('gov_reducer_percent', 8, 4)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('fiscal_rate_calendar');
        Schema::connection('central')->dropIfExists('fiscal_cred_pres');
        Schema::connection('central')->dropIfExists('fiscal_class_trib');
        Schema::connection('central')->dropIfExists('fiscal_cst_ibs_cbs');
    }
};
