<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('name')->nullable()->after('id')->comment('Razão social ou nome do titular');
            $table->string('trade_name')->nullable()->after('name')->comment('Nome fantasia');
            $table->string('person_type', 2)->nullable()->after('trade_name')->comment('Tipo de pessoa. Enum: pf=Pessoa física; pj=Pessoa jurídica');
            $table->string('document', 20)->nullable()->after('person_type')->comment('CPF ou CNPJ formatado');
            $table->string('document_digits', 14)->nullable()->unique()->after('document')->comment('CPF/CNPJ apenas dígitos para unicidade');
            $table->string('phone', 20)->nullable()->after('document_digits')->comment('Telefone principal');
            $table->string('email')->nullable()->after('phone')->comment('E-mail institucional da empresa');
            $table->json('address')->nullable()->after('email')->comment('Endereço completo (logradouro, número, bairro, cidade, UF, CEP, IBGE)');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['document_digits']);
            $table->dropColumn([
                'name',
                'trade_name',
                'person_type',
                'document',
                'document_digits',
                'phone',
                'email',
                'address',
            ]);
        });
    }
};
