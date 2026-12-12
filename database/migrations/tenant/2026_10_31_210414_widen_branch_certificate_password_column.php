<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->text('certificate_password')->nullable()->change()
                ->comment('Senha do certificado digital (armazenada criptografada)');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('certificate_password')->nullable()->change()
                ->comment('Senha do certificado digital (armazenada criptografada)');
        });
    }
};
