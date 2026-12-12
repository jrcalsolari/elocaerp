<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_required_fields', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 30)
                ->comment('Entidade do cadastro (partner, product)');
            $table->string('scope', 30)
                ->comment('Escopo da configuração (generic, leads, clients, product, etc.)');
            $table->string('field_key', 100)
                ->comment('Chave do campo escalares do formulário');
            $table->timestamps();

            $table->unique(['entity_type', 'scope', 'field_key']);
            $table->comment('Campos extras obrigatórios configurados pelo tenant por cadastro/escopo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_required_fields');
    }
};
