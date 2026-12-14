<?php

use App\Enums\EntityType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow configurável: arestas entre situações de um módulo (de → para), com regras.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 50)
                ->comment(ColumnCommentBuilder::forEnum('Módulo do workflow', EntityType::class));
            $table->foreignUuid('from_status_definition_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Situação de origem (nulo = de qualquer situação)')->fk('status_definitions')->build())
                ->constrained('status_definitions')->cascadeOnDelete();
            $table->foreignUuid('to_status_definition_id')
                ->comment(ColumnCommentBuilder::make('Situação de destino')->fk('status_definitions')->build())
                ->constrained('status_definitions')->cascadeOnDelete();
            $table->string('label', 100)->nullable()
                ->comment('Nome da ação exibida no menu (ex.: Faturar); vazio = nome da situação de destino');
            $table->string('required_permission', 150)->nullable()
                ->comment(ColumnCommentBuilder::make('Permissão exigida para executar a transição')->logicalFk('permissions', 'name')->build());
            $table->json('required_fields')->nullable()
                ->comment('Campos do registro que precisam estar preenchidos para executar a transição (lista de chaves)');
            $table->text('condition_tql')->nullable()
                ->comment('Condição TQL sobre o registro; a transição só aparece quando a condição é verdadeira');
            $table->boolean('requires_comment')->default(false)
                ->comment('Exige comentário de quem executa a transição');
            $table->boolean('requires_confirmation')->default(false)
                ->comment('Pede confirmação antes de executar a transição');
            $table->boolean('is_system')->default(false)
                ->comment('Transição criada pelo sistema a partir das transições do estado base');
            $table->boolean('is_active')->default(true)
                ->comment(SchemaComments::activeFlag('transição'));
            $table->unsignedInteger('sort_order')->default(0)
                ->comment('Ordem de exibição no menu de ações');
            $table->timestamps();

            $table->index(['entity_type', 'from_status_definition_id'], 'status_transitions_entity_from_index');
            $table->unique(['from_status_definition_id', 'to_status_definition_id'], 'status_transitions_from_to_unique');
            $table->comment('Workflow configurável de situações por módulo (de → para, permissão, comentário, campos, condição)');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_transitions');
    }
};
