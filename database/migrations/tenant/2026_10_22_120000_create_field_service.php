<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_activity_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Nome do tipo de atividade / tipo de O.S. de campo');
            $table->string('color', 20)->default('#3B82F6')->comment('Cor de exibição no calendário, listagens e apps de campo. Formato: #RRGGBB');
            $table->unsignedSmallInteger('default_duration_minutes')->default(60)->comment('Duração padrão em minutos');
            $table->json('rules')->nullable()->comment('Regras configuráveis (formulários, distância, anexos, etc.)');
            $table->json('skill_ids')->nullable()->comment('IDs de habilidades exigidas (referência field_skills)');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Nome da habilidade do colaborador');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_technicians', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->comment('Parceiro funcionário vinculado')->constrained('partners')->cascadeOnDelete();
            $table->foreignUuid('tenant_member_id')->nullable()->comment('Membro vinculado (login app gestor)')->constrained('tenant_members')->nullOnDelete();
            $table->boolean('license_active')->default(true)->comment('Consome licença Field Service');
            $table->json('skill_ids')->nullable()->comment('Habilidades do colaborador');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
            $table->unique('partner_id');
        });

        Schema::create('field_technician_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_technician_id')->comment('Colaborador dono do aparelho')->constrained('field_technicians')->cascadeOnDelete();
            $table->string('device_uid')->comment('Identificador único do aparelho');
            $table->string('platform', 40)->nullable()->comment('Plataforma do app (ios, android, web)');
            $table->timestamp('last_seen_at')->nullable()->comment('Última sincronização ou heartbeat do aparelho');
            $table->timestamps();
            $table->unique(['field_technician_id', 'device_uid']);
        });

        Schema::create('field_teams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Nome da equipe de campo');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_team_technician', function (Blueprint $table) {
            $table->foreignUuid('field_team_id')->comment('Equipe de campo')->constrained('field_teams')->cascadeOnDelete();
            $table->foreignUuid('field_technician_id')->comment('Colaborador membro da equipe')->constrained('field_technicians')->cascadeOnDelete();
            $table->primary(['field_team_id', 'field_technician_id']);
        });

        Schema::create('field_territories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Território geográfico / região');
            $table->json('bounds')->nullable()->comment('Limites geográficos opcionais');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_absences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_technician_id')->comment('Colaborador ausente')->constrained('field_technicians')->cascadeOnDelete();
            $table->dateTime('starts_at')->comment('Início da ausência');
            $table->dateTime('ends_at')->comment('Fim da ausência');
            $table->string('reason')->nullable()->comment('Motivo da ausência (férias, atestado, etc.)');
            $table->timestamps();
        });

        Schema::table('partner_addresses', function (Blueprint $table) {
            if (! Schema::hasColumn('partner_addresses', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('country')->comment('Latitude geocodificada');
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude')->comment('Longitude geocodificada');
            }
        });

        Schema::create('partner_location_sectors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_address_id')->comment('Endereço do cliente onde o setor existe')->constrained('partner_addresses')->cascadeOnDelete();
            $table->string('name')->comment('Setor / bloco da localização');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('partner_location_environments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_location_sector_id')->comment('Setor pai do ambiente')->constrained('partner_location_sectors')->cascadeOnDelete();
            $table->string('name')->comment('Ambiente / sala');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('commercial_document_id')->comment('O.S. pai (service_order)')->constrained('commercial_documents')->cascadeOnDelete();
            $table->foreignUuid('field_activity_type_id')->nullable()->comment('Tipo de atividade da visita')->constrained('field_activity_types')->nullOnDelete();
            $table->foreignUuid('partner_address_id')->nullable()->comment('Local do atendimento')->constrained('partner_addresses')->nullOnDelete();
            $table->unsignedTinyInteger('sequence')->default(1)->comment('Ordem da visita na O.S. (1–20)');
            $table->string('status', 30)->default('pending')->comment('Situação da visita (FieldVisitStatus)');
            $table->dateTime('scheduled_at')->nullable()->comment('Agendamento');
            $table->foreignUuid('responsible_technician_id')->nullable()->comment('Técnico responsável pela visita')->constrained('field_technicians')->nullOnDelete();
            $table->timestamp('delivery_received_at')->nullable()->comment('Indicador Recebido');
            $table->timestamp('delivery_viewed_at')->nullable()->comment('Indicador Visualizada');
            $table->foreignUuid('return_of_visit_id')->nullable()->comment('Visita de retorno pós-impedimento')->constrained('field_visits')->nullOnDelete();
            $table->text('impediment_notes')->nullable()->comment('Observações registradas ao reportar impedimento');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
            $table->unique(['commercial_document_id', 'sequence']);
        });

        Schema::create('field_visit_secondary_technician', function (Blueprint $table) {
            $table->foreignUuid('field_visit_id')->comment('Visita de campo')->constrained('field_visits')->cascadeOnDelete();
            $table->foreignUuid('field_technician_id')->comment('Técnico auxiliar na visita')->constrained('field_technicians')->cascadeOnDelete();
            $table->primary(['field_visit_id', 'field_technician_id']);
        });

        Schema::create('field_visit_status_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita afetada pela transição')->constrained('field_visits')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable()->comment('Situação anterior. Ref: App\Enums\FieldVisitStatus');
            $table->string('to_status', 30)->comment('Nova situação. Ref: App\Enums\FieldVisitStatus');
            $table->foreignUuid('tenant_member_id')->nullable()->comment('Usuário gestor que executou a transição')->constrained('tenant_members')->nullOnDelete();
            $table->foreignUuid('field_technician_id')->nullable()->comment('Técnico que executou a transição no app')->constrained('field_technicians')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable()->comment('Latitude no momento da transição');
            $table->decimal('longitude', 10, 7)->nullable()->comment('Longitude no momento da transição');
            $table->unsignedInteger('distance_to_site_meters')->nullable()->comment('Distância ao endereço da visita em metros');
            $table->json('metadata')->nullable()->comment('Dados extras da transição (app, versão, etc.)');
            $table->timestamps();
        });

        Schema::create('field_pendings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('commercial_document_id')->nullable()->comment('O.S. vinculada (opcional)')->constrained('commercial_documents')->nullOnDelete();
            $table->foreignUuid('field_visit_id')->nullable()->comment('Visita que originou a pendência')->constrained('field_visits')->nullOnDelete();
            $table->foreignUuid('asset_id')->nullable()->comment('Equipamento relacionado')->constrained('assets')->nullOnDelete();
            $table->string('title')->comment('Título resumido da pendência');
            $table->text('description')->nullable()->comment('Descrição detalhada');
            $table->string('status', 30)->default('open')->comment('Situação (open, resolved, cancelled)');
            $table->boolean('visible_to_customer')->default(false)->comment('Exibir na área do cliente');
            $table->dateTime('due_at')->nullable()->comment('Prazo para resolução');
            $table->timestamp('resolved_at')->nullable()->comment('Data e hora da resolução');
            $table->timestamps();
        });

        Schema::create('field_form_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Nome do modelo de formulário');
            $table->json('schema')->comment('Perguntas e condições (engine de formulários)');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_form_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_form_template_id')->comment('Modelo preenchido')->constrained('field_form_templates')->cascadeOnDelete();
            $table->foreignUuid('field_visit_id')->comment('Visita onde o formulário foi aplicado')->constrained('field_visits')->cascadeOnDelete();
            $table->json('answers')->nullable()->comment('Respostas capturadas (JSON por pergunta)');
            $table->string('context', 30)->comment('start, complete, impediment');
            $table->timestamps();
        });

        Schema::create('field_recurrences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->comment('Nome do plano de recorrência');
            $table->foreignUuid('field_activity_type_id')->nullable()->comment('Tipo de atividade gerada')->constrained('field_activity_types')->nullOnDelete();
            $table->foreignUuid('partner_id')->nullable()->comment('Cliente alvo da recorrência')->constrained('partners')->nullOnDelete();
            $table->json('rule')->comment('Regra de recorrência (intervalo, dias)');
            $table->date('next_run_on')->nullable()->comment('Próxima data prevista de geração');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_operational_vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('plate', 10)->unique()->comment('Placa do veículo operacional');
            $table->string('name')->nullable()->comment('Apelido ou descrição do veículo');
            $table->string('qr_code')->nullable()->unique()->comment('Código QR para checkout rápido');
            $table->unsignedInteger('odometer_km')->default(0)->comment('Quilometragem atual do odômetro');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::create('field_vehicle_checkouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_operational_vehicle_id')->comment('Veículo emprestado ou devolvido')->constrained('field_operational_vehicles')->cascadeOnDelete();
            $table->foreignUuid('field_technician_id')->comment('Colaborador responsável pelo checkout')->constrained('field_technicians')->cascadeOnDelete();
            $table->string('type', 20)->comment('checkout, checkin');
            $table->unsignedInteger('odometer_km')->nullable()->comment('Odômetro registrado na operação');
            $table->json('metadata')->nullable()->comment('Fotos, checklist e observações do checkout');
            $table->timestamps();
        });

        Schema::create('field_expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->nullable()->comment('Visita relacionada à despesa')->constrained('field_visits')->nullOnDelete();
            $table->foreignUuid('field_technician_id')->comment('Colaborador que lançou a despesa')->constrained('field_technicians')->cascadeOnDelete();
            $table->string('status', 30)->default('draft')->comment('Situação (draft, submitted, approved, rejected)');
            $table->decimal('amount', 15, 2)->comment('Valor da despesa');
            $table->string('description')->nullable()->comment('Descrição ou categoria da despesa');
            $table->timestamps();
        });

        Schema::create('field_gps_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_technician_id')->comment('Colaborador rastreado')->constrained('field_technicians')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7)->comment('Latitude capturada');
            $table->decimal('longitude', 10, 7)->comment('Longitude capturada');
            $table->unsignedSmallInteger('accuracy_meters')->nullable()->comment('Precisão horizontal em metros');
            $table->unsignedTinyInteger('battery_percent')->nullable()->comment('Nível de bateria do aparelho (0–100)');
            $table->timestamp('recorded_at')->comment('Momento da leitura GPS');
            $table->timestamps();
            $table->index(['field_technician_id', 'recorded_at']);
        });

        Schema::create('field_public_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('token', 64)->unique()->comment('Token opaco da URL pública');
            $table->string('purpose', 40)->comment('tracking, report, signature, quotation, service_request');
            $table->string('linkable_type')->comment('Classe do recurso vinculado (polimórfico)');
            $table->uuid('linkable_id')->comment('ID do recurso vinculado (polimórfico)');
            $table->index(['linkable_type', 'linkable_id']);
            $table->timestamp('expires_at')->nullable()->comment('Validade do link; nulo = sem expiração');
            $table->timestamps();
        });

        Schema::table('commercial_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('commercial_documents', 'field_activity_type_id')) {
                $table->foreignUuid('field_activity_type_id')->nullable()->after('warehouse_id')
                    ->comment('Tipo de atividade Field na O.S.')
                    ->constrained('field_activity_types')->nullOnDelete();
            }
            if (! Schema::hasColumn('commercial_documents', 'partner_address_id')) {
                $table->foreignUuid('partner_address_id')->nullable()->after('field_activity_type_id')
                    ->comment('Localização do serviço')
                    ->constrained('partner_addresses')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            if (Schema::hasColumn('commercial_documents', 'partner_address_id')) {
                $table->dropConstrainedForeignId('partner_address_id');
            }
            if (Schema::hasColumn('commercial_documents', 'field_activity_type_id')) {
                $table->dropConstrainedForeignId('field_activity_type_id');
            }
        });

        Schema::dropIfExists('field_public_links');
        Schema::dropIfExists('field_gps_points');
        Schema::dropIfExists('field_expenses');
        Schema::dropIfExists('field_vehicle_checkouts');
        Schema::dropIfExists('field_operational_vehicles');
        Schema::dropIfExists('field_recurrences');
        Schema::dropIfExists('field_form_submissions');
        Schema::dropIfExists('field_form_templates');
        Schema::dropIfExists('field_pendings');
        Schema::dropIfExists('field_visit_status_events');
        Schema::dropIfExists('field_visit_secondary_technician');
        Schema::dropIfExists('field_visits');
        Schema::dropIfExists('partner_location_environments');
        Schema::dropIfExists('partner_location_sectors');

        Schema::table('partner_addresses', function (Blueprint $table) {
            if (Schema::hasColumn('partner_addresses', 'latitude')) {
                $table->dropColumn(['latitude', 'longitude']);
            }
        });

        Schema::dropIfExists('field_absences');
        Schema::dropIfExists('field_territories');
        Schema::dropIfExists('field_team_technician');
        Schema::dropIfExists('field_teams');
        Schema::dropIfExists('field_technician_devices');
        Schema::dropIfExists('field_technicians');
        Schema::dropIfExists('field_skills');
        Schema::dropIfExists('field_activity_types');
    }
};
