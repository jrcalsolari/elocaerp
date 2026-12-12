<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_members', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment('Mesmo UUID do users.id no banco central');
            $table->string('name')->comment('Nome exibido nesta empresa');
            $table->string('email')->comment('E-mail exibido nesta empresa');
            $table->boolean('is_active')->default(true)->comment('False após desvincular da empresa');
            $table->timestamp('synced_at')->nullable()->comment('Última sincronização com o central');
            $table->timestamps();

            $table->index(['is_active', 'email']);
        });

        Schema::create('user_notification_mutes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_member_id')->comment('Membro que silenciou o evento. FK: tenant_members.id')->constrained('tenant_members')->cascadeOnDelete();
            $table->string('event_key')->comment('Evento silenciado só para este usuário nesta empresa');
            $table->timestamps();

            $table->unique(['tenant_member_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_mutes');
        Schema::dropIfExists('tenant_members');
    }
};
