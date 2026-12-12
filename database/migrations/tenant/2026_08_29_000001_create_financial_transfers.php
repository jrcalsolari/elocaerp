<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('from_account_id')->comment('Conta financeira de origem. FK: financial_accounts.id')->constrained('financial_accounts');
            $table->foreignUuid('to_account_id')->comment('Conta financeira de destino. FK: financial_accounts.id')->constrained('financial_accounts');
            $table->decimal('amount', 15, 2)->comment('Valor transferido entre contas');
            $table->date('transfer_date')->comment('Data da transferência');
            $table->string('description')->nullable()->comment('Observação ou motivo da transferência');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transfers');
    }
};
