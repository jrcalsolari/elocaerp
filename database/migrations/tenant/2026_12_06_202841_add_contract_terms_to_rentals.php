<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Condições contratuais da locação (reajuste e multas) como colunas consultáveis, e a natureza da cobrança
 * no título para saber o que já foi cobrado (multa) sem tabela paralela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->string('adjustment_index', 20)->nullable()->after('end_date')
                ->comment('Índice de reajuste do contrato de locação. Valores: ipca=IPCA; igpm=IGP-M; inpc=INPC; fixed=percentual fixo. Nulo = contrato sem reajuste');
            $table->decimal('adjustment_percent', 8, 4)->nullable()->after('adjustment_index')
                ->comment('Percentual de reajuste: o fixo combinado quando adjustment_index=fixed; para índices, o último percentual aplicado. Formato: decimal com até 4 casas');
            $table->unsignedSmallInteger('adjustment_frequency_months')->nullable()->after('adjustment_percent')
                ->comment('Periodicidade do reajuste em meses (ex.: 12 = anual). Nulo com índice definido = 12');
            $table->date('adjustment_base_date')->nullable()->after('adjustment_frequency_months')
                ->comment('Data-base do reajuste (aniversário do contrato). Nulo = data de início da locação');
            $table->date('last_adjusted_at')->nullable()->after('adjustment_base_date')
                ->comment('Data em que o último reajuste foi aplicado ao contrato');
            $table->decimal('early_termination_penalty_percent', 8, 4)->nullable()->after('last_adjusted_at')
                ->comment('Multa rescisória: percentual sobre o valor restante do contrato quando ele é encerrado antes do término. Formato: decimal com até 4 casas');
            $table->decimal('late_return_daily_fee', 15, 2)->nullable()->after('early_termination_penalty_percent')
                ->comment('Multa por atraso na devolução: valor cobrado por dia de atraso após a data de término. Formato: decimal com 2 casas');
        });

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->string('charge_kind', 40)->nullable()->after('type')
                ->comment('Natureza especial da cobrança. Valores: late_return_penalty=multa por atraso na devolução; early_termination_penalty=multa rescisória. Nulo = cobrança comum');
            $table->index(['commercial_document_id', 'charge_kind']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->dropIndex(['commercial_document_id', 'charge_kind']);
            $table->dropColumn('charge_kind');
        });

        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropColumn([
                'adjustment_index',
                'adjustment_percent',
                'adjustment_frequency_months',
                'adjustment_base_date',
                'last_adjusted_at',
                'early_termination_penalty_percent',
                'late_return_daily_fee',
            ]);
        });
    }
};
