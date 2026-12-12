<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->foreignUuid('financial_account_id')->nullable()
                ->after('type')
                ->comment('Conta financeira padrão para liquidação deste meio')
                ->constrained('financial_accounts')
                ->nullOnDelete();
            $table->string('scope', 20)->default('both')->after('financial_account_id')
                ->comment('Disponível em: receivable, payable, both');
            $table->unsignedSmallInteger('max_installments')->default(12)->after('scope')
                ->comment('Número máximo de parcelas permitidas');
            $table->unsignedSmallInteger('installment_interval_days')->default(30)->after('max_installments')
                ->comment('Intervalo em dias entre parcelas');
            $table->unsignedSmallInteger('first_installment_offset_days')->default(0)->after('installment_interval_days')
                ->comment('Dias até o vencimento da primeira parcela');
            $table->decimal('bank_fee', 15, 2)->nullable()->after('first_installment_offset_days')
                ->comment('Tarifa bancária fixa por transação');
            $table->decimal('operator_fee_percent', 8, 4)->nullable()->after('bank_fee')
                ->comment('Taxa percentual da operadora/cartão');
            $table->decimal('late_fee_percent', 8, 4)->nullable()->after('operator_fee_percent')
                ->comment('Multa por atraso (percentual)');
            $table->decimal('interest_percent', 8, 4)->nullable()->after('late_fee_percent')
                ->comment('Juros de mora (percentual ao mês)');
            $table->string('auto_confirm', 20)->default('never')->after('interest_percent')
                ->comment('never, always, receivable, payable');
            $table->boolean('available_pdv')->default(false)->after('auto_confirm')
                ->comment('Disponível no PDV');
            $table->boolean('generates_bank_slip')->default(false)->after('available_pdv')
                ->comment('Gera boleto bancário ao usar este meio');
        });

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->foreignUuid('chart_of_account_id')->nullable()
                ->after('cost_center_id')
                ->comment('Conta contábil de classificação do título')
                ->constrained('chart_of_accounts')
                ->nullOnDelete();
            $table->foreignUuid('payment_method_id')->nullable()
                ->after('chart_of_account_id')
                ->comment('Forma de pagamento prevista ou utilizada')
                ->constrained('payment_methods')
                ->nullOnDelete();
        });

        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->string('dre_group', 100)->nullable()->after('type')
                ->comment('Grupo do DRE gerencial');
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropColumn('dre_group');
        });

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropConstrainedForeignId('chart_of_account_id');
        });

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('financial_account_id');
            $table->dropColumn([
                'scope',
                'max_installments',
                'installment_interval_days',
                'first_installment_offset_days',
                'bank_fee',
                'operator_fee_percent',
                'late_fee_percent',
                'interest_percent',
                'auto_confirm',
                'available_pdv',
                'generates_bank_slip',
            ]);
        });
    }
};
