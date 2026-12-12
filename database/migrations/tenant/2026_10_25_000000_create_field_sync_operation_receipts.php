<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_sync_operation_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_technician_id')->comment('Colaborador que enviou a operação offline')->constrained('field_technicians')->cascadeOnDelete();
            $table->string('op_id', 64)->comment('Idempotency key gerada pelo app ao enfileirar a operação offline');
            $table->string('kind', 30)->comment('Tipo da operação offline (transition, pending, expense, attachment)');
            $table->uuid('result_id')->nullable()->comment('ID do registro resultante, devolvido novamente em caso de reenvio duplicado');
            $table->timestamps();

            $table->unique(['field_technician_id', 'op_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_sync_operation_receipts');
    }
};
