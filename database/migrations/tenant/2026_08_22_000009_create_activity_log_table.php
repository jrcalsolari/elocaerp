<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('log_name')->nullable()->index()
                ->comment('Canal ou contexto do log (ex.: default, partner)');
            $table->text('description')->comment('Descrição legível da atividade registrada');
            $table->string('subject_type')->nullable()
                ->comment('Tipo da entidade afetada (polimórfico)');
            $table->uuid('subject_id')->nullable()
                ->comment('Identificador da entidade afetada');
            $table->index(['subject_type', 'subject_id'], 'subject');
            $table->string('event')->nullable()
                ->comment('Evento disparado (ex.: created, updated, deleted)');
            $table->string('causer_type')->nullable()
                ->comment('Tipo do autor da ação (polimórfico, ex.: User)');
            $table->uuid('causer_id')->nullable()
                ->comment('Identificador do autor da ação');
            $table->index(['causer_type', 'causer_id'], 'causer');
            $table->json('attribute_changes')->nullable()
                ->comment('Alterações de atributos (old/new) para auditoria');
            $table->json('properties')->nullable()
                ->comment('Propriedades adicionais do evento');
            $table->timestamps();

            $table->comment('Log de atividades e auditoria do tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
