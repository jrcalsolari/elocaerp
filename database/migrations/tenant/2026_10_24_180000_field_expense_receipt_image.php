<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_expenses', function (Blueprint $table) {
            $table->text('receipt_image')->nullable()->after('description')->comment('Comprovante (data URL ou base64) enviado pelo app');
        });
    }

    public function down(): void
    {
        Schema::table('field_expenses', function (Blueprint $table) {
            $table->dropColumn('receipt_image');
        });
    }
};
