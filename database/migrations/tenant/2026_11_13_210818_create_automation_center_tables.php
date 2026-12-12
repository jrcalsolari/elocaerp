<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('catalog_key', 80)->nullable()->unique()->comment('Chave do catálogo global quando o agente é pré-instalado');
            $table->string('name')->comment('Nome do cargo em português exibido na central');
            $table->text('instructions')->comment('O que o agente deve fazer, em linguagem natural');
            $table->string('autonomy', 32)->default('fix')->comment('Nível de autonomia: observe, fix ou full_work');
            $table->uuid('permission_role_id')->nullable()->comment(ColumnCommentBuilder::make('Perfil de permissão Spatie')->fk('roles')->build());
            $table->boolean('can_destructive')->default(false)->comment('Permite apagar, estornar e ações destrutivas');
            $table->boolean('internet_access')->default(false)->comment('Pode usar busca na internet via LLM');
            $table->string('internet_access_reason', 500)->nullable()->comment('Frase exibida explicando por que precisa de internet');
            $table->boolean('needs_connection')->default(false)->comment('Instruções indicam uso de API externa configurada');
            $table->string('needs_connection_reason', 500)->nullable()->comment('Frase exibida sobre conexão externa necessária');
            $table->boolean('enabled')->default(false)->comment('Agente ligado e executando automações');
            $table->unsignedSmallInteger('failure_count')->default(0)->comment('Falhas consecutivas para pausa automática');
            $table->boolean('paused_by_failures')->default(false)->comment('Pausado após muitas falhas seguidas');
            $table->uuid('created_by')->nullable()->comment(ColumnCommentBuilder::make('Usuário que criou o agente')->fk('users')->build());
            $table->timestamps();
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);
        });

        Schema::create('agent_automations', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('agent_id')->nullable()->comment(ColumnCommentBuilder::make('Agente legado ou modelo do catálogo')->fk('agents')->build())->constrained('agents')->nullOnDelete();
            $table->string('name')->comment('Nome do fluxo exibido na central');
            $table->boolean('enabled')->default(false)->comment('Fluxo ligado');
            $table->json('flow_graph')->comment('Blocos e ligações do canvas (nós e arestas)');
            $table->json('trigger_config')->comment('Gatilhos: evento, intervalo em minutos ou horário diário');
            $table->json('filter_config')->nullable()->comment('Filtro opcional em linguagem de campo');
            $table->timestamp('last_triggered_at')->nullable()->comment('Última vez que o gatilho foi avaliado');
            $table->timestamp('last_run_at')->nullable()->comment('Última execução concluída ou iniciada');
            $table->timestamps();
        });

        Schema::create('agent_runs', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('agent_id')->nullable()->comment(ColumnCommentBuilder::make('Agente executado em passo, se houver')->fk('agents')->build())->constrained('agents')->nullOnDelete();
            $table->foreignUuid('agent_automation_id')->nullable()->comment(ColumnCommentBuilder::make('Automação que disparou')->fk('agent_automations')->build())->constrained('agent_automations')->nullOnDelete();
            $table->string('trigger_kind', 40)->comment('Origem: event, interval ou schedule');
            $table->string('subject_type', 120)->nullable()->comment('Classe ou tipo do registro alvo');
            $table->uuid('subject_id')->nullable()->comment('Identificador do registro alvo');
            $table->string('idempotency_key', 191)->nullable()->comment('Evita reprocessar o mesmo evento');
            $table->string('status', 32)->comment('running, completed, failed, skipped');
            $table->text('summary')->nullable()->comment('Frase para o dono no diário');
            $table->json('steps_log')->nullable()->comment('Passos executados no fluxo');
            $table->boolean('used_internet')->default(false)->comment('Usou busca na internet nesta execução');
            $table->text('error_message')->nullable()->comment('Erro em linguagem comum');
            $table->timestamp('started_at')->nullable()->comment('Início da execução');
            $table->timestamp('finished_at')->nullable()->comment('Fim da execução');
            $table->timestamps();

            $table->unique(['agent_automation_id', 'idempotency_key'], 'agent_runs_idempotency_unique');
        });

        Schema::create('automation_connections', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('catalog_key', 80)->nullable()->comment('Bloco pronto do catálogo quando aplicável');
            $table->string('name')->comment('Nome em português da conexão');
            $table->string('base_url', 500)->comment('URL base da API');
            $table->string('auth_type', 32)->default('bearer')->comment('bearer, header ou none');
            $table->text('credentials')->nullable()->comment('Credenciais criptografadas (token ou header)');
            $table->unsignedSmallInteger('timeout_seconds')->default(15)->comment('Timeout HTTP em segundos');
            $table->boolean('enabled')->default(false)->comment('Conexão ativa');
            $table->uuid('created_by')->nullable()->comment(ColumnCommentBuilder::make('Usuário criador da conexão')->fk('users')->build());
            $table->timestamps();
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);
        });

        Schema::create('automation_connection_actions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('automation_connection_id')->comment(ColumnCommentBuilder::make('Conexão HTTP')->fk('automation_connections')->build())->constrained('automation_connections')->cascadeOnDelete();
            $table->string('name')->comment('Nome da ação exposta como tool do agente');
            $table->string('http_method', 8)->default('GET')->comment('GET, POST, PUT, PATCH');
            $table->string('path', 500)->comment('Caminho relativo à base_url');
            $table->boolean('enabled')->default(true)->comment('Ação disponível');
            $table->timestamps();
        });

        Schema::create('automation_field_maps', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('automation_connection_action_id')->comment(ColumnCommentBuilder::make('Ação da conexão')->fk('automation_connection_actions')->build())->constrained('automation_connection_actions')->cascadeOnDelete();
            $table->string('source_field', 120)->comment('Campo do Gestão Hub ou contexto');
            $table->string('target_field', 120)->comment('Campo esperado pela API');
            $table->string('mode', 32)->default('map')->comment('map, fixed ou agent_decides');
            $table->string('fixed_value', 500)->nullable()->comment('Valor fixo quando mode é fixed');
            $table->unsignedSmallInteger('sort_order')->default(0)->comment('Ordem de montagem do payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_field_maps');
        Schema::dropIfExists('automation_connection_actions');
        Schema::dropIfExists('automation_connections');
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('agent_automations');
        Schema::dropIfExists('agents');
    }
};
