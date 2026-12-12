<?php

use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->foreignUuid('warehouse_id')->nullable()->after('branch_id')
                ->comment(ColumnCommentBuilder::make('Depósito de referência para consulta de estoque')
                    ->fk('warehouses')
                    ->build())
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });
    }
};
