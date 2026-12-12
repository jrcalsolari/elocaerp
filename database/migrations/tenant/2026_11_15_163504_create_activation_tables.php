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
        Schema::create('activation_projects', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do projeto de implantação');
            $table->text('objective')->nullable()->comment('Objetivo informado na abertura do projeto');
            $table->string('segment')->nullable()->comment('Segmento da empresa informado na abertura');
            $table->string('responsible_name')->nullable()->comment('Nome do responsável pela implantação');
            $table->string('status', 20)->default('draft')->comment('Situação do projeto: draft, collecting ou ready');
            $table->date('period_start')->nullable()->comment('Início do período histórico informado');
            $table->date('period_end')->nullable()->comment('Fim do período histórico informado');
            $table->boolean('rental_confirmed')->default(false)->comment('Confirmação humana de bem, série e contrato quando a empresa loca');
            $table->uuid('created_by')->nullable()->comment('Usuário que abriu o projeto');
            $table->timestamps();
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);

            $table->comment('Projeto de implantação do Ativador');
        });

        Schema::create('activation_files', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('activation_project_id')
                ->comment(ColumnCommentBuilder::make('Projeto de implantação')->fk('activation_projects')->build())
                ->constrained('activation_projects')->cascadeOnDelete();
            $table->string('original_name')->comment('Nome original do arquivo enviado');
            $table->string('storage_path')->comment('Caminho interno do arquivo guardado');
            $table->string('sha256', 64)->comment('Hash SHA-256 do arquivo. Não autentica a assinatura digital');
            $table->unsignedBigInteger('byte_size')->comment('Tamanho do arquivo em bytes');
            $table->string('state', 20)->comment('Estado: received, interpreted, validated, effected ou error');
            $table->string('detected_model', 4)->nullable()->comment('Modelo fiscal detectado, como 55 para NF-e');
            $table->string('identity_strategy', 40)->nullable()->comment('Estratégia de identidade do modelo');
            $table->string('identity_value', 90)->nullable()->comment('Identidade do documento dentro da estratégia');
            $table->text('error_message')->nullable()->comment('Motivo pelo qual o arquivo não foi efetivado');
            $table->json('normalized')->nullable()->comment('Contrato normalizado usado pelo restante do Ativador');
            $table->json('classification')->nullable()->comment('Classificação comercial e pendências. Não bloqueia cadastro');
            $table->foreignUuid('fiscal_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento fiscal usado como evidência')->fk('fiscal_documents')->build())
                ->constrained('fiscal_documents')->nullOnDelete();
            $table->string('link_mode', 20)->nullable()->comment('created quando o Ativador gravou o fiscal; reused quando reutilizou um fiscal já existente');
            $table->json('divergences')->nullable()->comment('Diferenças entre o arquivo e o fiscal já existente, sem sobrescrever o documento');
            $table->timestamps();

            $table->index(['activation_project_id', 'identity_strategy', 'identity_value'], 'activation_files_identity_index');
            $table->comment('Arquivo recebido por um projeto do Ativador');
        });

        Schema::create('activation_proposals', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('activation_project_id')
                ->comment(ColumnCommentBuilder::make('Projeto de implantação')->fk('activation_projects')->build())
                ->constrained('activation_projects')->cascadeOnDelete();
            $table->foreignUuid('activation_file_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Arquivo que originou a proposta')->fk('activation_files')->build())
                ->constrained('activation_files')->nullOnDelete();
            $table->string('kind', 30)->comment('Tipo da proposta: partner, product ou operation_nature');
            $table->string('status', 20)->default('pending')->comment('Situação da proposta: pending, approved ou rejected');
            $table->string('match_status', 20)->comment('Resultado da conciliação: new, existing, role ou conflict');
            $table->string('natural_key', 191)->comment('Chave natural da proposta dentro do projeto');
            $table->json('payload')->comment('Dados propostos, com o depois da diferença');
            $table->json('current_snapshot')->nullable()->comment('Dados atuais, com o antes da diferença');
            $table->string('subject_type')->nullable()->comment('Classe do registro gravado na aprovação');
            $table->uuid('subject_id')->nullable()->comment('Identificador do registro gravado na aprovação');
            $table->timestamps();

            $table->unique(['activation_project_id', 'natural_key'], 'activation_proposals_natural_key_unique');
            $table->comment('Proposta de cadastro ou configuração do Ativador');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activation_proposals');
        Schema::dropIfExists('activation_files');
        Schema::dropIfExists('activation_projects');
    }
};
