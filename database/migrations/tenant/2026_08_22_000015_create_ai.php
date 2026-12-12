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
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da conversa. Formato: UUID v4');
            $table->uuid('user_id')
                ->comment('Usuário proprietário da conversa. FK lógica: users.id');
            $table->string('title')->nullable()->comment('Título exibido da conversa');
            $table->string('status', 20)->default('active')
                ->comment('Situação da conversa (ex.: active, archived)');
            $table->timestamps();

            $table->comment('Conversas do assistente IA in-app');
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('ai_conversation_id')
                ->comment(ColumnCommentBuilder::make('Conversa de IA vinculada')
                    ->fk('ai_conversations')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('role', 20)
                ->comment('Papel da mensagem (ex.: user, assistant, system, tool)');
            $table->text('content')->comment('Conteúdo textual da mensagem');
            $table->json('actions')->nullable()
                ->comment('Ações propostas ou executadas pelo assistente');
            $table->json('metadata')->nullable()->comment('Metadados da mensagem (tokens, modelo, etc.)');
            $table->timestamps();

            $table->comment('Mensagens das conversas do assistente IA');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
