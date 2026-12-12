<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_storage_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_technician_id')->comment('Técnico que solicitou')->constrained('field_technicians')->cascadeOnDelete();
            $table->foreignUuid('field_visit_id')->nullable()->comment('Visita associada, se houver')->constrained('field_visits')->nullOnDelete();
            $table->foreignUuid('product_id')->comment('Produto/peça solicitada')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 14, 4)->comment('Quantidade solicitada');
            $table->string('status', 20)->default('pending')->comment('pending, delivered, cancelled');
            $table->text('notes')->nullable()->comment('Observações do técnico');
            $table->timestamp('delivered_at')->nullable()->comment('Quando atendida no depósito/mochila');
            $table->timestamps();
        });

        Schema::create('field_visit_signatures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita assinada')->constrained('field_visits')->cascadeOnDelete();
            $table->string('role', 40)->comment('customer, technician, witness, other');
            $table->string('signer_name', 255)->nullable()->comment('Nome de quem assinou');
            $table->text('signature')->comment('Assinatura (data URL ou vetor)');
            $table->timestamp('signed_at')->comment('Momento da assinatura');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visit_signatures');
        Schema::dropIfExists('field_storage_requests');
    }
};
