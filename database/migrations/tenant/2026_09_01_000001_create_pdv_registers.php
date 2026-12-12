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
        Schema::create('pdv_registers', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do caixa (ex.: Caixa 01 — Balcão)');
            $table->string('code', 30)->nullable()->comment('Código interno opcional');
            $table->foreignUuid('branch_id')
                ->comment(ColumnCommentBuilder::make('Filial')
                    ->fk('branches')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('financial_account_id')
                ->comment(ColumnCommentBuilder::make('Conta financeira vinculada')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained()->restrictOnDelete();
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('caixa PDV'));
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
            $table->comment('Cadastro de caixas PDV (terminais de venda)');
        });

        Schema::table('pdv_cash_sessions', function (Blueprint $table) {
            $table->foreignUuid('pdv_register_id')->nullable()->after('uuid')
                ->comment(ColumnCommentBuilder::make('Caixa PDV')
                    ->fk('pdv_registers')
                    ->build())
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pdv_cash_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pdv_register_id');
        });

        Schema::dropIfExists('pdv_registers');
    }
};
