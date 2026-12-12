<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('roles', function (Blueprint $table) {
            $table->string('label')->nullable()->after('name')->comment('Nome amigável do perfil exibido na UI');
            $table->boolean('is_system')->default(false)->after('guard_name')->comment('Perfil protegido do sistema (admin/operator)');
        });

        Schema::connection('central')->create('role_notification_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('role_id')->comment('Perfil Spatie (roles.id)');
            $table->string('event_key')->comment('Chave do evento de notificação (catálogo)');
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->unique(['role_id', 'event_key']);
        });

    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('role_notification_subscriptions');

        Schema::connection('central')->table('roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'is_system']);
        });
    }
};
