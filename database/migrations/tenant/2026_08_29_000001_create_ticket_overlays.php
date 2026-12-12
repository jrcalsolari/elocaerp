<?php

use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketOccurrenceType;
use App\Enums\TicketOccurrenceVisibility;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sla_policies', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da política de SLA');
            $table->boolean('is_default')->default(false)
                ->comment('Política padrão aplicada quando nenhuma outra é escolhida');
            $table->boolean('pause_on_waiting')->default(true)
                ->comment('Pausa o relógio de resolução enquanto o chamado está aguardando');
            $table->boolean('use_business_hours')->default(true)
                ->comment('Prazos em minutos úteis da filial (true) ou calendário corrido (false)');
            $table->json('targets')
                ->comment('Metas por prioridade: first_response_minutes e resolution_minutes');
            $table->timestamps();

            $table->comment('Políticas de SLA para chamados de atendimento');
        });

        Schema::create('branch_attendance_windows', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('branch_id')
                ->comment(ColumnCommentBuilder::make('Filial da janela de atendimento')
                    ->fk('branches')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')
                ->comment('Dia da semana (0=domingo … 6=sábado)');
            $table->time('start_time')->comment('Início do expediente');
            $table->time('end_time')->comment('Fim do expediente');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('janela de atendimento'));
            $table->timestamps();

            $table->index(['branch_id', 'weekday']);
            $table->comment('Janelas de atendimento comercial por filial e dia da semana');
        });

        Schema::create('branch_holidays', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial do feriado')
                    ->fk('branches')
                    ->extra('Nulo = feriado válido para todas as filiais')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->date('date')->comment('Data do feriado');
            $table->string('name')->comment('Nome do feriado');
            $table->boolean('recurring')->default(false)
                ->comment('Repete anualmente no mesmo dia/mês');
            $table->timestamps();

            $table->index(['branch_id', 'date']);
            $table->comment('Feriados que pausam o SLA de atendimento');
        });

        Schema::create('ticket_details', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Chamado (documento comercial type=ticket)')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('category', 30)->default(TicketCategory::Other->value)
                ->comment(ColumnCommentBuilder::forEnum('Categoria do chamado', TicketCategory::class));
            $table->string('priority', 20)->default(TicketPriority::Medium->value)
                ->comment(ColumnCommentBuilder::forEnum('Prioridade do chamado', TicketPriority::class));
            $table->string('channel', 20)->default(TicketChannel::Internal->value)
                ->comment(ColumnCommentBuilder::forEnum('Canal de abertura', TicketChannel::class));
            $table->uuid('assigned_to')->nullable()
                ->comment(ColumnCommentBuilder::make('Responsável pelo atendimento')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->string('requester_name')->nullable()
                ->comment('Nome do solicitante (portal)');
            $table->string('requester_email')->nullable()
                ->comment('E-mail do solicitante (portal)');
            $table->foreignUuid('sla_policy_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Política de SLA aplicada')
                    ->fk('sla_policies')
                    ->build())
                ->constrained('sla_policies')->nullOnDelete();
            $table->foreignUuid('operational_commitment_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Reserva (documento type=reservation) vinculada ao chamado')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->nullOnDelete();
            $table->timestamp('first_response_due_at')->nullable()
                ->comment('Prazo limite para primeira resposta (hora útil da filial)');
            $table->timestamp('resolution_due_at')->nullable()
                ->comment('Prazo limite para resolução (hora útil da filial)');
            $table->timestamp('first_responded_at')->nullable()
                ->comment('Momento da primeira resposta ao cliente');
            $table->timestamp('resolved_at')->nullable()
                ->comment('Momento em que o chamado foi resolvido');
            $table->timestamp('closed_at')->nullable()
                ->comment('Momento do encerramento definitivo');
            $table->timestamp('current_stage_entered_at')->nullable()
                ->comment('Início do intervalo de situação atual (relógio ao vivo)');
            $table->unsignedInteger('reopen_count')->default(0)
                ->comment('Quantidade de reaberturas após resolução');
            $table->timestamps();

            $table->unique('commercial_document_id');
            $table->comment('Overlay operacional de SLA e atendimento do chamado');
        });

        Schema::create('ticket_stage_intervals', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Chamado vinculado')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('status', 30)
                ->comment(ColumnCommentBuilder::forEnum('Situação do intervalo', TicketStatus::class));
            $table->timestamp('entered_at')->comment('Entrada na situação');
            $table->timestamp('exited_at')->nullable()
                ->comment('Saída da situação (nulo = intervalo aberto)');
            $table->unsignedInteger('duration_seconds')->nullable()
                ->comment('Duração em segundos de parede ao fechar o intervalo');
            $table->uuid('entered_by_user_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Usuário que iniciou o intervalo')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->timestamps();

            $table->index(['commercial_document_id', 'exited_at']);
            $table->comment('Histórico de tempo por situação (time-in-status) do chamado');
        });

        Schema::create('ticket_occurrences', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Chamado vinculado')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('type', 30)
                ->comment(ColumnCommentBuilder::forEnum('Tipo da ocorrência', TicketOccurrenceType::class));
            $table->text('body')->nullable()->comment('Texto da ocorrência');
            $table->uuid('user_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Autor da ocorrência')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->string('user_name')->nullable()->comment('Nome do autor quando sem user_id');
            $table->string('visibility', 20)->default(TicketOccurrenceVisibility::Internal->value)
                ->comment(ColumnCommentBuilder::forEnum('Visibilidade da ocorrência', TicketOccurrenceVisibility::class));
            $table->json('metadata')->nullable()->comment('Metadados (from/to status, duração, etc.)');
            $table->timestamp('occurred_at')->comment('Momento da ocorrência');
            $table->timestamps();

            $table->index(['commercial_document_id', 'occurred_at']);
            $table->comment('Timeline tipada de ocorrências do chamado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_occurrences');
        Schema::dropIfExists('ticket_stage_intervals');
        Schema::dropIfExists('ticket_details');
        Schema::dropIfExists('branch_holidays');
        Schema::dropIfExists('branch_attendance_windows');
        Schema::dropIfExists('sla_policies');
    }
};
