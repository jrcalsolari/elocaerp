<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_technicians', function (Blueprint $table) {
            $table->json('mobile_policy')->nullable()->after('skill_ids')
                ->comment('Overrides de política do app (espelho FC settings.cellphone por técnico)');
        });

        Schema::table('field_expenses', function (Blueprint $table) {
            $table->string('expense_kind', 20)->default('expense')->after('status')
                ->comment('expense=despesa operacional; reimbursement=reembolso (paridade FC reimbursements)');
        });

        Schema::create('field_visit_geofence_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita (task) monitorada')->constrained('field_visits')->cascadeOnDelete();
            $table->foreignUuid('field_technician_id')->comment('Colaborador que registrou')->constrained('field_technicians')->cascadeOnDelete();
            $table->string('event', 10)->comment('entry|exit');
            $table->decimal('latitude', 10, 7)->nullable()->comment('Coordenada no evento');
            $table->decimal('longitude', 10, 7)->nullable()->comment('Coordenada no evento');
            $table->timestamp('recorded_at')->comment('Momento do evento no dispositivo');
            $table->timestamps();
        });

        Schema::create('field_visit_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita avaliada')->constrained('field_visits')->cascadeOnDelete();
            $table->unsignedTinyInteger('stars')->comment('Nota 1–5');
            $table->text('comments')->nullable()->comment('Comentário do cliente');
            $table->string('public_token', 64)->unique()->comment('Token link público pós-visita');
            $table->timestamp('submitted_at')->nullable()->comment('Preenchido pelo cliente');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visit_ratings');
        Schema::dropIfExists('field_visit_geofence_events');
        Schema::table('field_expenses', function (Blueprint $table) {
            $table->dropColumn('expense_kind');
        });
        Schema::table('field_technicians', function (Blueprint $table) {
            $table->dropColumn('mobile_policy');
        });
    }
};
