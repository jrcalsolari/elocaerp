<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->mediumText('customer_signature')->nullable()->change()
                ->comment('Assinatura do cliente capturada no aplicativo. Formato: data URL PNG.');
        });

        if (Schema::hasTable('field_visit_signatures')) {
            Schema::table('field_visit_signatures', function (Blueprint $table) {
                $table->mediumText('signature')->change()
                    ->comment('Assinatura capturada no aplicativo. Formato: data URL PNG.');
            });
        }
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            $table->text('customer_signature')->nullable()->change()
                ->comment('Assinatura do cliente (base64 ou token de captura)');
        });

        if (Schema::hasTable('field_visit_signatures')) {
            Schema::table('field_visit_signatures', function (Blueprint $table) {
                $table->text('signature')->change()
                    ->comment('Assinatura (data URL ou vetor)');
            });
        }
    }
};
