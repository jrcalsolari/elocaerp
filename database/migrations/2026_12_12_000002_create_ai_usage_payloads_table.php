<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('ai_usage_payloads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('usage_event_id')->unique()->comment('Evento de uso (ai_usage_events) a que os textos pertencem.');
            $table->longText('instructions')->nullable()->comment('Instruções de sistema enviadas ao modelo.');
            $table->longText('input_text')->nullable()->comment('Mensagem de entrada do turno (pergunta do usuário ou tarefa).');
            $table->longText('history')->nullable()->comment('Histórico de mensagens enviado junto (JSON).');
            $table->longText('output_text')->nullable()->comment('Texto final devolvido pelo modelo.');
            $table->longText('tool_calls')->nullable()->comment('Passos do turno: ferramentas chamadas, argumentos e resultados (JSON).');
            $table->timestamp('purged_at')->nullable()->comment('Quando os textos foram apagados pela política de retenção.');
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('ai_usage_payloads');
    }
};
