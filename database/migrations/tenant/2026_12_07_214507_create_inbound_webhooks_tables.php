<?php

use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundSignatureAlgorithm;
use App\Enums\InboundSignatureEncoding;
use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookOperationMode;
use App\Enums\InboundWebhookStatus;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central de webhooks de entrada: configuração (URL + HMAC + de/para), log de eventos recebidos
 * e vínculo ID externo × ID interno para distinguir inclusão de atualização.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_webhooks', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name', 120)->comment('Nome do webhook exibido na central');
            $table->string('description', 500)->nullable()->comment('Descrição livre do propósito da integração');
            $table->string('source_system', 80)->comment('Sistema de origem (ex.: shopify); agrupa os vínculos de ID externo entre webhooks do mesmo sistema');
            $table->string('token', 64)->unique()->comment('Token público que compõe a URL de recebimento. Formato: 48 caracteres aleatórios');
            $table->text('signing_secret')->comment('Segredo HMAC criptografado usado para validar a assinatura do corpo');
            $table->text('previous_signing_secret')->nullable()->comment('Segredo anterior criptografado, aceito até previous_secret_expires_at após rotação');
            $table->timestamp('previous_secret_expires_at')->nullable()->comment('Fim do período de carência do segredo anterior');
            $table->string('signature_header', 80)->default('X-Signature')->comment('Header HTTP que traz a assinatura');
            $table->string('signature_algorithm', 16)->default(InboundSignatureAlgorithm::Sha256->value)->comment(ColumnCommentBuilder::forEnum('Algoritmo HMAC da assinatura', InboundSignatureAlgorithm::class));
            $table->string('signature_encoding', 16)->default(InboundSignatureEncoding::Hex->value)->comment(ColumnCommentBuilder::forEnum('Codificação da assinatura', InboundSignatureEncoding::class));
            $table->string('signature_prefix', 40)->nullable()->comment('Prefixo removido da assinatura antes de comparar (ex.: sha256=)');
            $table->string('timestamp_header', 80)->nullable()->comment('Header com timestamp Unix assinado junto ao corpo (anti-replay); vazio desliga');
            $table->unsignedInteger('timestamp_tolerance_seconds')->default(300)->comment('Diferença máxima aceita entre o timestamp do header e o relógio do servidor');
            $table->json('ip_allowlist')->nullable()->comment('Lista de IPs ou CIDRs autorizados; vazio aceita qualquer origem');
            $table->string('target_key', 60)->comment('Destino curado que recebe os dados (ex.: sale, partner, financial_title_receivable)');
            $table->string('operation_mode', 20)->default(InboundWebhookOperationMode::Upsert->value)->comment(ColumnCommentBuilder::forEnum('Comportamento quando o ID externo já tem vínculo', InboundWebhookOperationMode::class));
            $table->string('external_id_path', 255)->nullable()->comment('Caminho no payload do ID externo do registro principal. Formato: $.order.id');
            $table->string('event_id_path', 255)->nullable()->comment('Caminho no payload do ID único do evento (idempotência). Formato: $.event_id; vazio usa hash do corpo');
            $table->json('filter_rules')->nullable()->comment('Condição geral para processar o evento: {match: all|any, rules: [{path, operator, value}]}');
            $table->string('principal_mode', 20)->default(InboundPrincipalRunMode::Always->value)->comment(ColumnCommentBuilder::forEnum('Quando o destino principal roda em relação às ações condicionais', InboundPrincipalRunMode::class));
            $table->json('routes')->nullable()->comment('Ações condicionais avaliadas em ordem; cada uma com condição, destino, modo, ID externo, de/para e opção de parar as seguintes');
            $table->json('mapping')->nullable()->comment('De/para de campos: grupo principal e grupos filhos com caminhos e transformações');
            $table->json('sample_payload')->nullable()->comment('Último payload de amostra usado para montar o mapeamento');
            $table->timestamp('listening_until')->nullable()->comment('Enquanto no futuro, eventos recebidos só são capturados como amostra');
            $table->boolean('trigger_flows')->default(false)->comment('Dispara fluxos da Central de agentes após processar o evento');
            $table->foreignUuid('acting_user_id')->nullable()->comment(ColumnCommentBuilder::make('Usuário cujo perfil executa a gravação')->fk('users')->build());
            $table->string('status', 40)->default(InboundWebhookStatus::Active->value)->comment(ColumnCommentBuilder::make('Situação do webhook')->enum(InboundWebhookStatus::class)->logicalFk('status_definitions', 'key')->build());
            $table->timestamp('last_received_at')->nullable()->comment('Data e hora do último evento recebido');
            $table->uuid('created_by')->nullable()->comment(ColumnCommentBuilder::make('Usuário que criou o webhook')->fk('users')->build());
            $table->timestamp('created_at')->nullable()->comment(SchemaComments::CREATED_AT);
            $table->timestamp('updated_at')->nullable()->comment(SchemaComments::UPDATED_AT);
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);
        });

        Schema::create('inbound_webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('inbound_webhook_id')->comment(ColumnCommentBuilder::make('Webhook que recebeu o evento')->fk('inbound_webhooks')->build())->constrained('inbound_webhooks')->cascadeOnDelete();
            $table->string('idempotency_key', 191)->comment('Chave que evita processar o mesmo evento duas vezes (ID do evento ou hash do corpo)');
            $table->boolean('is_test')->default(false)->comment('Evento disparado pela tela (teste), não por sistema externo');
            $table->foreignUuid('replay_of_id')->nullable()->comment(ColumnCommentBuilder::make('Evento original quando este é um reprocessamento')->fk('inbound_webhook_deliveries')->build());
            $table->string('source_ip', 45)->nullable()->comment('IP de origem da requisição');
            $table->json('headers')->nullable()->comment('Headers recebidos, sem credenciais nem assinatura');
            $table->json('payload')->nullable()->comment('Corpo JSON recebido');
            $table->unsignedInteger('payload_bytes')->default(0)->comment('Tamanho do corpo em bytes');
            $table->boolean('signature_valid')->default(false)->comment('Assinatura HMAC conferida com sucesso');
            $table->string('external_id', 191)->nullable()->comment('ID externo do registro principal extraído do payload');
            $table->string('status', 40)->default(InboundWebhookDeliveryStatus::Received->value)->comment(ColumnCommentBuilder::make('Situação do processamento do evento')->enum(InboundWebhookDeliveryStatus::class)->logicalFk('status_definitions', 'key')->build());
            $table->unsignedSmallInteger('attempts')->default(0)->comment('Tentativas de processamento realizadas');
            $table->json('actions_run')->nullable()->comment('Ações executadas no evento, em ordem (chave, nome, situação)');
            $table->json('result')->nullable()->comment('Registros criados ou atualizados (destino, id interno, id externo, ação)');
            $table->json('errors')->nullable()->comment('Erros por campo do mapeamento ou da validação');
            $table->text('error_message')->nullable()->comment('Resumo do erro em linguagem comum');
            $table->unsignedInteger('duration_ms')->nullable()->comment('Duração do processamento em milissegundos');
            $table->timestamp('processed_at')->nullable()->comment('Data e hora em que o processamento terminou');
            $table->timestamp('created_at')->nullable()->comment(SchemaComments::CREATED_AT);
            $table->timestamp('updated_at')->nullable()->comment(SchemaComments::UPDATED_AT);

            $table->unique(['inbound_webhook_id', 'idempotency_key'], 'inbound_webhook_deliveries_idempotency_unique');
            $table->index(['inbound_webhook_id', 'created_at'], 'inbound_webhook_deliveries_webhook_created_index');
            $table->index(['status', 'created_at'], 'inbound_webhook_deliveries_status_created_index');
        });

        Schema::create('inbound_webhook_record_links', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('source_system', 80)->comment('Sistema de origem do ID externo');
            $table->string('entity_key', 120)->comment('Destino ou filho vinculado. Formato: sale ou sale.items');
            $table->string('external_id', 191)->comment('ID do registro no sistema de origem');
            $table->string('internal_type', 191)->comment('Classe do modelo interno vinculado');
            $table->uuid('internal_id')->comment('ID do registro interno vinculado');
            $table->foreignUuid('parent_link_id')->nullable()->comment(ColumnCommentBuilder::make('Vínculo do registro pai quando este é filho')->fk('inbound_webhook_record_links')->build());
            $table->foreignUuid('inbound_webhook_id')->nullable()->comment(ColumnCommentBuilder::make('Webhook que criou o vínculo')->fk('inbound_webhooks')->build())->constrained('inbound_webhooks')->nullOnDelete();
            $table->foreignUuid('last_delivery_id')->nullable()->comment(ColumnCommentBuilder::make('Último evento que gravou neste vínculo')->fk('inbound_webhook_deliveries')->build())->constrained('inbound_webhook_deliveries')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment(SchemaComments::CREATED_AT);
            $table->timestamp('updated_at')->nullable()->comment(SchemaComments::UPDATED_AT);

            $table->unique(['source_system', 'entity_key', 'external_id'], 'inbound_webhook_record_links_external_unique');
            $table->index(['internal_type', 'internal_id'], 'inbound_webhook_record_links_internal_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_webhook_record_links');
        Schema::dropIfExists('inbound_webhook_deliveries');
        Schema::dropIfExists('inbound_webhooks');
    }
};
