<?php

use App\Enums\ConstrutorPageStatus;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('construtor_pages', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da página do construtor de telas');
            $table->string('slug')->unique()->comment('Slug único para rota e identificação');
            $table->text('description')->nullable()->comment('Descrição da finalidade da página');
            $table->string('icon', 64)->default('table')->comment('Ícone exibido no menu');
            $table->json('schema')->comment('Schema declarativo da página (campos, layout, ações)');
            $table->string('status', 20)->default('draft')
                ->comment(ColumnCommentBuilder::forEnum('Situação da página', ConstrutorPageStatus::class));
            $table->string('menu_section')->nullable()
                ->comment('Seção do menu lateral onde a página aparece');
            $table->string('menu_label')->nullable()->comment('Rótulo exibido no menu');
            $table->json('required_permissions')->nullable()
                ->comment('Permissões necessárias para acessar a página');
            $table->uuid('published_version_id')->nullable()
                ->comment('Versão publicada em produção. FK lógica: construtor_page_versions.id');
            $table->uuid('created_by')
                ->comment('Usuário criador. FK lógica: users.id');
            $table->uuid('updated_by')->nullable()
                ->comment('Último usuário editor. FK lógica: users.id');
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Páginas dinâmicas criadas no Construtor de telas');
        });

        Schema::create('construtor_page_versions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('page_id')
                ->comment(ColumnCommentBuilder::make('Página do construtor de telas vinculada')
                    ->fk('construtor_pages')
                    ->build())
                ->constrained('construtor_pages')->cascadeOnDelete();
            $table->unsignedInteger('version')->comment('Número sequencial da versão');
            $table->json('schema')->comment('Snapshot do schema nesta versão');
            $table->text('prompt')->nullable()->comment('Prompt usado para gerar ou alterar a versão');
            $table->json('patch')->nullable()->comment('Patch JSON aplicado sobre versão anterior');
            $table->uuid('created_by')
                ->comment('Usuário que criou a versão. FK lógica: users.id');
            $table->timestamps();

            $table->unique(['page_id', 'version']);

            $table->comment('Histórico versionado de schemas do construtor de telas');
        });

        Schema::create('construtor_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('page_id')
                ->comment(ColumnCommentBuilder::make('Página em edição')
                    ->fk('construtor_pages')
                    ->build())
                ->constrained('construtor_pages')->cascadeOnDelete();
            $table->uuid('user_id')
                ->comment('Usuário da sessão de edição. FK lógica: users.id');
            $table->string('status', 20)->default('active')
                ->comment('Situação da conversa (ex.: active, archived)');
            $table->timestamps();

            $table->comment('Conversas de edição IA no Construtor de telas');
        });

        Schema::create('construtor_messages', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('conversation_id')
                ->comment(ColumnCommentBuilder::make('Conversa do construtor de telas vinculada')
                    ->fk('construtor_conversations')
                    ->build())
                ->constrained('construtor_conversations')->cascadeOnDelete();
            $table->string('role', 20)
                ->comment('Papel da mensagem (ex.: user, assistant, system)');
            $table->text('content')->comment('Conteúdo textual da mensagem');
            $table->json('metadata')->nullable()->comment('Metadados da mensagem (modelo, tokens, etc.)');
            $table->timestamps();

            $table->comment('Mensagens das conversas Construtor de telas');
        });

        Schema::create('construtor_connections', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da conexão HTTP externa');
            $table->text('description')->nullable()->comment('Descrição da integração');
            $table->string('base_url')->comment('URL base da API externa');
            $table->string('auth_type', 20)->default('bearer')
                ->comment('Tipo de autenticação. Enum: bearer=Token Bearer; header=Cabeçalho customizado');
            $table->text('credentials')->comment('Credenciais criptografadas (token ou cabeçalho)');
            $table->json('allowed_operations')->comment('Operações HTTP permitidas via proxy');
            $table->unsignedSmallInteger('timeout_seconds')->default(15)
                ->comment('Timeout das requisições em segundos');
            $table->boolean('is_active')->default(true)->comment(SchemaComments::activeFlag('conexão do construtor de telas'));
            $table->uuid('created_by')
                ->comment('Usuário criador. FK lógica: users.id');
            $table->uuid('updated_by')->nullable()
                ->comment('Último usuário editor. FK lógica: users.id');
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Conexões HTTP externas para páginas do construtor de telas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('construtor_messages');
        Schema::dropIfExists('construtor_conversations');
        Schema::dropIfExists('construtor_page_versions');
        Schema::dropIfExists('construtor_connections');
        Schema::dropIfExists('construtor_pages');
    }
};
