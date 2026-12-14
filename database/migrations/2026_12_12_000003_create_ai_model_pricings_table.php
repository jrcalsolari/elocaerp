<?php

use App\Enums\AiUsageOperation;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('ai_model_pricings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 64)->comment('Provedor de IA (openai, anthropic, eleven...).');
            $table->string('model', 128)->comment('Modelo; terminar com * casa por prefixo (ex.: gpt-5.4-mini*).');
            $table->string('operation', 32)->default(AiUsageOperation::Text->value)
                ->comment(ColumnCommentBuilder::forEnum('Tipo de chamada a que o preço se aplica', AiUsageOperation::class));
            $table->unsignedBigInteger('min_context_tokens')->default(0)
                ->comment('Faixa de contexto: o preço vale quando a entrada do passo tem ao menos estes tokens (contexto longo).');
            $table->decimal('input_per_mtok_usd', 14, 6)->default(0)->comment('USD por 1 milhão de tokens de entrada sem cache.');
            $table->decimal('cached_input_per_mtok_usd', 14, 6)->nullable()->comment('USD por 1M tokens de entrada lidos do cache; nulo = tarifa de entrada.');
            $table->decimal('cache_write_per_mtok_usd', 14, 6)->nullable()->comment('USD por 1M tokens gravados em cache; nulo = tarifa de entrada.');
            $table->decimal('output_per_mtok_usd', 14, 6)->default(0)->comment('USD por 1 milhão de tokens de saída (inclui raciocínio).');
            $table->decimal('per_unit_usd', 14, 8)->nullable()->comment('USD por unidade não-token (caractere de voz, segundo de áudio, imagem).');
            $table->string('unit_type', 32)->nullable()->comment('Unidade de per_unit_usd: characters, seconds, images.');
            $table->date('effective_from')->comment('Início da vigência do preço.');
            $table->date('effective_to')->nullable()->comment('Fim da vigência (nulo = vigente).');
            $table->string('source_url', 255)->nullable()->comment('Página oficial de onde o preço foi copiado.');
            $table->text('notes')->nullable()->comment('Observações internas sobre o preço.');
            $table->timestamps();

            $table->index(['provider', 'operation', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('ai_model_pricings');
    }
};
