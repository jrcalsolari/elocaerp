<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_expense_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_expense_id')->comment('Despesa rateada')->constrained('field_expenses')->cascadeOnDelete();
            $table->foreignUuid('commercial_document_id')->comment('O.S. que absorve parte da despesa')->constrained('commercial_documents')->cascadeOnDelete();
            $table->foreignUuid('field_visit_id')->nullable()->comment('Visita de referência na O.S.')->constrained('field_visits')->nullOnDelete();
            $table->decimal('amount', 15, 2)->comment('Valor rateado nesta O.S.');
            $table->decimal('share_percent', 8, 4)->nullable()->comment('Percentual do total (0–100)');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_expense_allocations');
    }
};
