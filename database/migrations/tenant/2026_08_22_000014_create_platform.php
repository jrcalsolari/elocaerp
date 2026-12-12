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
        Schema::create('webhooks', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do webhook. Formato: UUID v4');
            $table->string('url')->comment('URL de destino para entrega do evento');
            $table->string('event', 50)->comment('Evento inscrito (ex.: commercial_document.approved)');
            $table->string('secret')->nullable()->comment('Segredo para assinatura HMAC das entregas');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('webhook'));
            $table->timestamp('last_triggered_at')->nullable()
                ->comment('Data e hora da última entrega bem-sucedida');
            $table->timestamps();

            $table->comment('Webhooks outbound para integrações externas');
        });

        Schema::create('pdv_cash_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da sessão. Formato: UUID v4');
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial do PDV')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('financial_account_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conta financeira do caixa')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->uuid('opened_by')->nullable()
                ->comment('Usuário que abriu o caixa. FK lógica: users.id');
            $table->uuid('closed_by')->nullable()
                ->comment('Usuário que fechou o caixa. FK lógica: users.id');
            $table->decimal('opening_balance', 15, 2)->default(0)->comment('Saldo informado na abertura');
            $table->decimal('closing_balance', 15, 2)->nullable()->comment('Saldo informado no fechamento');
            $table->string('status', 20)->default('open')
                ->comment('Situação da sessão (ex.: open, closed)');
            $table->timestamp('opened_at')->comment('Data e hora de abertura do caixa');
            $table->timestamp('closed_at')->nullable()->comment('Data e hora de fechamento do caixa');
            $table->timestamps();

            $table->comment('Sessões de caixa do PDV');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdv_cash_sessions');
        Schema::dropIfExists('webhooks');
    }
};
