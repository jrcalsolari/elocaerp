<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_interactive_tools', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name', 120)->comment('Nome da ferramenta interativa criada pelo copiloto');
            $table->string('description', 500)->nullable()->comment('Para que serve a ferramenta, em uma frase');
            $table->json('spec')
                ->comment('Definição declarativa validada no servidor: entradas, fórmulas seguras, seções e consultas agregadas (nunca SQL nem código)');
            $table->uuid('owner_user_id')
                ->comment('Usuário que criou e é dono da ferramenta. FK lógica: users.id');
            $table->string('visibility', 20)->default('private')
                ->comment('Quem vê a ferramenta (ex.: private=só o dono, company=toda a empresa)');
            $table->foreignUuid('source_conversation_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Conversa do copiloto em que a ferramenta foi criada')->fk('ai_conversations')->build())
                ->constrained('ai_conversations')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_user_id', 'visibility']);
            $table->comment('Ferramentas interativas (calculadoras, simuladores) criadas pelo copiloto e salvas pelos usuários');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interactive_tools');
    }
};
