<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->date('competence_date')->nullable()->after('issue_date')
                ->comment('Data de competência contábil');
            $table->decimal('interest_amount', 15, 2)->nullable()->after('withholding_amount')
                ->comment('Juros aplicados ao título');
            $table->decimal('discount_amount', 15, 2)->nullable()->after('interest_amount')
                ->comment('Desconto aplicado ao título');
            $table->text('notes')->nullable()->after('description')
                ->comment('Observações internas');
        });
    }

    public function down(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->dropColumn([
                'competence_date',
                'interest_amount',
                'discount_amount',
                'notes',
            ]);
        });
    }
};
