<?php

use App\Enums\FinancialTitleType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 20)->unique()->comment('Código hierárquico da conta contábil');
            $table->string('name')->comment('Nome descritivo da conta');
            $table->string('type', 30)->comment('Natureza da conta (ex.: asset, liability, revenue, expense)');
            $table->foreignUuid('parent_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conta pai na hierarquia')
                    ->fk('chart_of_accounts')
                    ->build())
                ->constrained('chart_of_accounts')->nullOnDelete();
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('conta contábil'));
            $table->timestamps();

            $table->comment('Plano de contas contábil do tenant');
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 20)->unique()->comment('Código do centro de custo');
            $table->string('name')->comment('Nome do centro de custo');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('centro de custo'));
            $table->timestamps();

            $table->comment('Centros de custo para alocação financeira');
        });

        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da conta financeira (ex.: Caixa, Bradesco CC)');
            $table->string('type', 30)->default('bank')
                ->comment('Tipo da conta (ex.: bank, cash, credit_card)');
            $table->string('bank_code', 10)->nullable()->comment('Código COMPE/ISPB do banco');
            $table->string('agency', 20)->nullable()->comment('Agência bancária');
            $table->string('account_number', 30)->nullable()->comment('Número da conta bancária');
            $table->decimal('balance', 15, 2)->default(0)->comment('Saldo atual da conta');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('conta financeira'));
            $table->timestamps();

            $table->comment('Contas bancárias e caixas para movimentação financeira');
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da forma de pagamento');
            $table->string('type', 30)->default('cash')
                ->comment('Tipo da forma (ex.: cash, pix, bank_transfer, credit_card)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('forma de pagamento'));
            $table->timestamps();

            $table->comment('Formas de pagamento aceitas pelo tenant');
        });

        Schema::create('financial_titles', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do título. Formato: UUID v4');
            $table->string('type', 10)
                ->comment(ColumnCommentBuilder::forEnum('Tipo do título financeiro', FinancialTitleType::class));
            $table->string('status', 30)->default('open')
                ->comment('Situação do título (ex.: open, partial, paid, cancelled)');
            $table->foreignUuid('partner_id')->nullable()
                ->comment(SchemaComments::partnerId())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial de origem')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('billing_cycle_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ciclo de faturamento vinculado')
                    ->fk('billing_cycles')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('fiscal_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento fiscal vinculado')
                    ->fk('fiscal_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('cost_center_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Centro de custo alocado')
                    ->fk('cost_centers')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('description')->nullable()->comment('Descrição ou histórico do título');
            $table->decimal('amount', 15, 2)->comment('Valor líquido do título');
            $table->decimal('gross_amount', 15, 2)->nullable()->comment('Valor bruto antes de retenções');
            $table->decimal('withholding_amount', 15, 2)->default(0)->comment('Total de retenções');
            $table->decimal('paid_amount', 15, 2)->default(0)->comment('Valor já quitado');
            $table->date('due_date')->comment('Data de vencimento');
            $table->date('issue_date')->nullable()->comment('Data de emissão ou competência');
            $table->unsignedSmallInteger('installment')->default(1)->comment('Número da parcela atual');
            $table->unsignedSmallInteger('installments_total')->default(1)->comment('Total de parcelas do título');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'status', 'due_date']);

            $table->comment('Títulos financeiros — contas a receber e a pagar');
        });

        Schema::create('financial_settlements', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da baixa. Formato: UUID v4');
            $table->foreignUuid('financial_title_id')
                ->comment(ColumnCommentBuilder::make('Título financeiro quitado')
                    ->fk('financial_titles')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('financial_account_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conta financeira utilizada')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('payment_method_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Forma de pagamento utilizada')
                    ->fk('payment_methods')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->decimal('amount', 15, 2)->comment('Valor baixado nesta operação');
            $table->date('settled_at')->comment('Data da quitação');
            $table->text('notes')->nullable()->comment('Observações da baixa');
            $table->uuid('created_by')->nullable()
                ->comment('Usuário que registrou a baixa. FK lógica: users.id');
            $table->timestamps();

            $table->comment('Baixas (quitações) de títulos financeiros');
        });

        Schema::create('financial_settlement_reversals', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('financial_settlement_id')
                ->comment(ColumnCommentBuilder::make('Baixa estornada')
                    ->fk('financial_settlements')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->text('reason')->comment('Motivo do estorno da baixa');
            $table->uuid('reversed_by')->nullable()
                ->comment('Usuário que estornou a baixa. FK lógica: users.id');
            $table->timestamp('reversed_at')->comment('Data e hora do estorno');
            $table->timestamps();

            $table->comment('Estornos de baixas financeiras');
        });

        Schema::create('cash_flow_entries', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('financial_account_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conta financeira movimentada')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('chart_of_account_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conta contábil classificadora')
                    ->fk('chart_of_accounts')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('cost_center_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Centro de custo alocado')
                    ->fk('cost_centers')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('type', 10)->comment('Natureza do lançamento (ex.: in, out)');
            $table->decimal('amount', 15, 2)->comment('Valor do lançamento');
            $table->date('entry_date')->comment('Data do lançamento no fluxo de caixa');
            $table->string('description')->nullable()->comment('Descrição do lançamento');
            $table->string('reference_type')->nullable()
                ->comment('Tipo polimórfico da origem (ex.: FinancialSettlement)');
            $table->uuid('reference_id')->nullable()->comment('Identificador da origem polimórfica');
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);

            $table->comment('Lançamentos de fluxo de caixa');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_flow_entries');
        Schema::dropIfExists('financial_settlement_reversals');
        Schema::dropIfExists('financial_settlements');
        Schema::dropIfExists('financial_titles');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('financial_accounts');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('chart_of_accounts');
    }
};
