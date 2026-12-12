<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_member_id')->comment('Destinatário da notificação. FK: tenant_members.id')->constrained('tenant_members')->cascadeOnDelete();
            $table->string('event_key')->comment('Chave do evento que gerou a notificação');
            $table->string('title')->comment('Título exibido no sino');
            $table->text('body')->nullable()->comment('Corpo/resumo da notificação');
            $table->string('url')->nullable()->comment('Link Inertia ao clicar na notificação');
            $table->timestamp('read_at')->nullable()->comment('Quando o usuário marcou como lida');
            $table->timestamps();

            $table->index(['tenant_member_id', 'read_at', 'created_at']);
            $table->index(['tenant_member_id', 'event_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
