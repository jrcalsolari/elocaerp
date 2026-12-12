<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_document_taxes', function (Blueprint $table) {
            $table->string('tax_code', 20)->change()->comment(
                'Código do imposto (ex.: ICMS, ISS, PIS, IBS_MUNICIPAL). Até 20 caracteres.',
            );
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_document_taxes', function (Blueprint $table) {
            $table->string('tax_code', 10)->change()->comment(
                'Código do imposto (ex.: ICMS, ISS, PIS)',
            );
        });
    }
};
