<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_label_print_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')
                ->comment('Nome da configuração de impressão reutilizável');
            $table->foreignUuid('product_label_id')->constrained('product_labels')->cascadeOnDelete()
                ->comment('Modelo de etiqueta vinculado');
            $table->string('source_type', 16)
                ->comment('Origem dos dados. Enum: product; asset');
            $table->json('placeholder_mappings')
                ->comment('Mapa token→campo, ex. {"{{titulo}}":"produto.nome"}');
            $table->boolean('active')->default(true)
                ->comment('Indica se a configuração está disponível para impressão');
            $table->timestamps();

            $table->unique('name');
        });

        Schema::table('product_label_print_configs', function (Blueprint $table) {
            $table->comment('Configurações salvas de impressão de etiquetas com mapeamento de placeholders');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_label_print_configs');
    }
};
