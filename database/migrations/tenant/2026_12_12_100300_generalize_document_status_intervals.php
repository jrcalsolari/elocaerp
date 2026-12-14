<?php

use App\Enums\EntityType;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico único de situações para todos os módulos (antes só documentos comerciais/OS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_status_intervals', function (Blueprint $table) {
            $table->uuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial vinculado (nulo para registros de outros módulos)')->fk('commercial_documents')->build())
                ->change();
            $table->string('entity_type', 50)->nullable()->after('id')
                ->comment(ColumnCommentBuilder::make('Módulo de situação do registro')->ref(EntityType::class)->build());
            $table->string('subject_type', 150)->nullable()->after('entity_type')
                ->comment('Classe do registro (morph) cujo histórico de situação é registrado');
            $table->uuid('subject_id')->nullable()->after('subject_type')
                ->comment('Identificador do registro (morph) cujo histórico de situação é registrado');
            $table->foreignUuid('status_definition_id')->nullable()->after('status')
                ->comment(ColumnCommentBuilder::make('Situação do intervalo')->fk('status_definitions')->build())
                ->constrained('status_definitions')->nullOnDelete();
            $table->foreignUuid('status_transition_id')->nullable()->after('status_definition_id')
                ->comment(ColumnCommentBuilder::make('Transição que abriu o intervalo (nulo = mudança feita pelo sistema)')->fk('status_transitions')->build())
                ->constrained('status_transitions')->nullOnDelete();
            $table->text('comment')->nullable()->after('status_transition_id')
                ->comment('Comentário informado ao entrar na situação');
            $table->timestamp('sla_alerted_at')->nullable()->after('duration_seconds')
                ->comment('Quando o alerta de prazo (SLA) da situação foi emitido');

            $table->index(['subject_type', 'subject_id', 'exited_at'], 'document_status_intervals_subject_index');
            $table->index(['status_definition_id', 'exited_at'], 'document_status_intervals_definition_open_index');
        });
    }

    public function down(): void
    {
        Schema::table('document_status_intervals', function (Blueprint $table) {
            $table->dropIndex('document_status_intervals_subject_index');
            $table->dropIndex('document_status_intervals_definition_open_index');
            $table->dropConstrainedForeignId('status_transition_id');
            $table->dropConstrainedForeignId('status_definition_id');
            $table->dropColumn(['entity_type', 'subject_type', 'subject_id', 'comment', 'sla_alerted_at']);
        });
    }
};
