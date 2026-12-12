<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('construtor_schema_tables', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('slug', 64)->unique()->comment('Identificador da tabela extensão (sem prefixo ext_)');
            $table->string('table_name', 80)->unique()->comment('Nome físico da tabela MySQL (prefixo ext_)');
            $table->string('label')->comment('Rótulo legível da entidade para UI e catálogo IA');
            $table->json('definition')->comment('Definição declarativa: colunas, FKs e revisão');
            $table->unsignedInteger('revision')->default(1)->comment('Versão da definição aplicada no tenant');
            $table->uuid('created_by_page_id')->nullable()
                ->comment('Página do construtor de telas que originou a tabela. FK lógica: construtor_pages.id');
            $table->uuid('created_by')->nullable()
                ->comment('Usuário que criou a tabela. FK lógica: users.id');
            $table->timestamps();

            $table->comment('Registro de tabelas extensão criadas pelo Construtor (prefixo ext_)');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('construtor_schema_tables');
    }
};
