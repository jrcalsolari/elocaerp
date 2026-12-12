<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->string('priority', 20)->nullable()->after('status')
                ->comment('Prioridade operacional da O.S.: low, medium, high, urgent, very_urgent');
            $table->dateTime('entry_at')->nullable()->after('issue_date')
                ->comment('Data e hora de entrada do equipamento / abertura operacional');
            $table->dateTime('due_at')->nullable()->after('entry_at')
                ->comment('Prazo de conclusão / saída prevista da O.S.');
            $table->foreignUuid('cost_center_id')->nullable()->after('warehouse_id')
                ->comment('Centro de custo vinculado à O.S.')
                ->constrained('cost_centers')->nullOnDelete();
            $table->decimal('other_amount', 15, 2)->default(0)->after('freight_amount')
                ->comment('Outros valores da O.S. (acréscimos diversos). Formato: decimal com 2 casas');
            $table->boolean('show_total_on_print')->default(true)->after('total')
                ->comment('Exibir valor total na impressão da O.S.');
        });
    }

    public function down(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropColumn([
                'priority',
                'entry_at',
                'due_at',
                'other_amount',
                'show_total_on_print',
            ]);
        });
    }
};
