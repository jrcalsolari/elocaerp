<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->text('status_message')->nullable()->change()
                ->comment('Motivo da rejeição ou retorno SEFAZ/ADN. Inclui xMotivo e a validação do XML');
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->string('status_message')->nullable()->change()
                ->comment('Mensagem de retorno SEFAZ/ADN (xMotivo ou equivalente)');
        });
    }
};
