<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->foreignUuid('pdv_session_id')->nullable()->after('sales_channel_id')
                ->comment(ColumnCommentBuilder::make('Sessão de caixa PDV vinculada')
                    ->fk('pdv_cash_sessions')
                    ->build())
                ->constrained('pdv_cash_sessions')->nullOnDelete();
        });

        Schema::table('pdv_cash_sessions', function (Blueprint $table) {
            $table->decimal('expected_balance', 15, 2)->nullable()->after('closing_balance')
                ->comment('Saldo esperado calculado no fechamento');
            $table->decimal('counted_balance', 15, 2)->nullable()->after('expected_balance')
                ->comment('Valor contado fisicamente na gaveta (opcional)');
            $table->decimal('variance', 15, 2)->nullable()->after('counted_balance')
                ->comment('Diferença entre contado e esperado');
        });

        Schema::create('pdv_cash_movements', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('pdv_cash_session_id')
                ->comment(ColumnCommentBuilder::make('Sessão de caixa')
                    ->fk('pdv_cash_sessions')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('type', 30)
                ->comment('Tipo: opening, supply, withdrawal, close, variance, sale');
            $table->decimal('amount', 15, 2)->comment('Valor da movimentação operacional');
            $table->boolean('post_to_financial')->default(false)
                ->comment('Se gerou título/baixa no financeiro');
            $table->foreignUuid('partner_id')->nullable()
                ->comment(SchemaComments::partnerId())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('payment_method_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Forma de pagamento')
                    ->fk('payment_methods')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Pedido comercial vinculado')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('financial_title_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Título financeiro gerado')
                    ->fk('financial_titles')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('financial_settlement_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Baixa financeira')
                    ->fk('financial_settlements')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('cash_flow_entry_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Lançamento de fluxo de caixa')
                    ->fk('cash_flow_entries')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->text('notes')->nullable()->comment('Observações');
            $table->uuid('created_by')->nullable()
                ->comment('Usuário responsável. FK lógica: users.id');
            $table->timestamps();

            $table->index(['pdv_cash_session_id', 'type']);

            $table->comment('Movimentações operacionais de caixa PDV com rastreio financeiro');
        });

        Schema::create('pdv_scales', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome identificador da balança');
            $table->string('model', 100)->nullable()->comment('Modelo/fabricante');
            $table->string('protocol', 50)->default('stub')->comment('Protocolo de comunicação (stub v1)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('balança'));
            $table->timestamps();

            $table->comment('Cadastro de balanças PDV (stub v1)');
        });

        Schema::create('pdv_scale_channels', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('pdv_scale_id')
                ->comment(ColumnCommentBuilder::make('Balança')
                    ->fk('pdv_scales')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('port', 50)->nullable()->comment('Porta serial ou identificador');
            $table->unsignedInteger('baud_rate')->nullable()->comment('Taxa de transmissão serial');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('canal balança'));
            $table->timestamps();

            $table->comment('Canais de comunicação com balanças PDV (stub v1)');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdv_scale_channels');
        Schema::dropIfExists('pdv_scales');
        Schema::dropIfExists('pdv_cash_movements');
        Schema::table('pdv_cash_sessions', function (Blueprint $table) {
            $table->dropColumn(['expected_balance', 'counted_balance', 'variance']);
        });
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pdv_session_id');
        });
    }
};
