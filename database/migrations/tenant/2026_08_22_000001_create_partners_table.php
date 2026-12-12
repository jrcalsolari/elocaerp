<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome de exibição ou razão social resumida do parceiro');
            $table->string('email')->nullable()->comment('E-mail principal de contato comercial');
            $table->string('status')->default('active')->comment('Situação do cadastro no tenant (ex.: active, inactive)');
            $table->timestamps();

            $table->comment('Parceiro comercial — cliente, fornecedor, lead, transportadora, etc.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
