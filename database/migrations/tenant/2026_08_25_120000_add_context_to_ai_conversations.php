<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->string('context_key')->nullable()->after('status')
                ->comment('Chave do contexto de negócio ativo (ex.: partner:uuid, commercial_document:uuid)');
            $table->json('context')->nullable()->after('context_key')
                ->comment('Snapshot do contexto de negócio carregado para o assistente');
            $table->json('pending_approvals')->nullable()->after('context')
                ->comment('Ações pendentes de confirmação do usuário');
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropColumn(['context_key', 'context', 'pending_approvals']);
        });
    }
};
