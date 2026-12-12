<?php

use App\Enums\ImportRunPhase;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execuções do assistente de importação de cadastros (planilha/JSON): arquivo no bucket temporário,
 * de/para escolhido, resultado da simulação e da importação. Log de execução, não dado de negócio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('user_id')->comment('Usuário que iniciou a importação. FK lógica: users.id');
            $table->string('entity_key', 80)->comment('Cadastro de destino, mesma chave da exportação da listagem (ex.: partners.clients, warehouses)');
            $table->string('phase', 20)->default(ImportRunPhase::Analyzing->value)->comment(ColumnCommentBuilder::forEnum('Etapa da importação', ImportRunPhase::class));
            $table->string('file_key', 500)->comment('Chave do arquivo enviado no bucket temporário. Formato: {tenant}/incoming/{uuid}/{arquivo}');
            $table->string('file_name', 255)->comment('Nome original do arquivo enviado');
            $table->unsignedBigInteger('file_size')->default(0)->comment('Tamanho do arquivo em bytes');
            $table->string('format', 10)->nullable()->comment('Formato detectado do arquivo. Enum: xlsx=Excel, csv=CSV, json=JSON');
            $table->json('sheets')->nullable()->comment('Abas disponíveis no arquivo (Excel)');
            $table->string('sheet', 120)->nullable()->comment('Aba escolhida para importar');
            $table->unsignedInteger('header_row')->default(1)->comment('Linha do cabeçalho no arquivo (base 1)');
            $table->json('headers')->nullable()->comment('Nomes das colunas do arquivo, na ordem');
            $table->json('sample')->nullable()->comment('Primeiras linhas de dados, para a prévia do de/para');
            $table->unsignedInteger('total_rows')->nullable()->comment('Quantidade de linhas de dados do arquivo');
            $table->string('header_signature', 64)->nullable()->index()->comment('Hash das colunas do arquivo, usado para lembrar o de/para em arquivos com o mesmo layout');
            $table->json('column_map')->nullable()->comment('De/para: nome da coluna do arquivo => campo do cadastro');
            $table->json('options')->nullable()->comment('Regras da importação: modo (só criar/criar e atualizar/só atualizar), chave de correspondência e política por relacionamento');
            $table->string('validated_hash', 64)->nullable()->comment('Hash do de/para e das regras usados na última simulação; a importação exige que não tenham mudado');
            $table->json('summary')->nullable()->comment('Resumo da última simulação ou importação: novos, atualizados, relacionamentos criados, valores não encontrados');
            $table->json('errors')->nullable()->comment('Erros por linha da última simulação ou importação (limitados)');
            $table->unsignedInteger('error_count')->default(0)->comment('Total de erros da última simulação ou importação');
            $table->unsignedInteger('processed_rows')->default(0)->comment('Linhas já processadas na etapa atual (progresso)');
            $table->string('message', 500)->nullable()->comment('Última mensagem exibida ao usuário sobre a etapa');
            $table->timestamp('started_at')->nullable()->comment('Início da etapa atual');
            $table->timestamp('finished_at')->nullable()->comment('Fim da importação (concluída ou com falha)');
            $table->timestamp('created_at')->nullable()->comment(SchemaComments::CREATED_AT);
            $table->timestamp('updated_at')->nullable()->comment(SchemaComments::UPDATED_AT);

            $table->index(['user_id', 'entity_key'], 'import_runs_user_entity_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
