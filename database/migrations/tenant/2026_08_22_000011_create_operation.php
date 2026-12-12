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
        Schema::create('inspection_checklists', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('inspection_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial type=inspection')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->cascadeOnDelete();
            $table->string('item')->comment('Descrição do item verificado no checklist');
            $table->boolean('passed')->nullable()
                ->comment('Resultado da verificação. true=Aprovado; false=Reprovado; null=Não avaliado');
            $table->text('notes')->nullable()
                ->comment('Observações específicas do item do checklist');
            $table->timestamps();

            $table->comment('Itens de checklist de uma vistoria');
        });

        Schema::create('damages', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('inspection_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial type=inspection que registrou o dano')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ativo danificado')
                    ->fk('assets')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('severity', 30)->default('minor')
                ->comment('Gravidade do dano. Valores típicos: minor, moderate, severe');
            $table->text('description')
                ->comment('Descrição detalhada do dano constatado');
            $table->decimal('estimated_cost', 15, 2)->nullable()
                ->comment('Custo estimado de reparo ou indenização. Formato: decimal com 2 casas');
            $table->timestamps();

            $table->comment('Dano constatado em vistoria de retorno ou conferência');
        });

        Schema::create('substitutions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da substituição. Formato: UUID v4');
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial (locação) da substituição')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('original_asset_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ativo original substituído')
                    ->fk('assets')
                    ->build())
                ->constrained('assets')->nullOnDelete();
            $table->foreignUuid('replacement_asset_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ativo substituto alocado')
                    ->fk('assets')
                    ->build())
                ->constrained('assets')->nullOnDelete();
            $table->string('status', 30)->default('pending')
                ->comment('Situação da substituição. Valores típicos: pending, completed, cancelled');
            $table->timestamp('substituted_at')->nullable()
                ->comment('Data e hora em que a substituição foi efetivada');
            $table->text('reason')->nullable()
                ->comment('Motivo da substituição do ativo');
            $table->timestamps();

            $table->comment('Substituição de ativo durante locação');
        });

        Schema::create('maintenances', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da manutenção. Formato: UUID v4');
            $table->foreignUuid('asset_id')
                ->comment(ColumnCommentBuilder::make('Ativo em manutenção')
                    ->fk('assets')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial vinculado (ordem de serviço)')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('inspection_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Vistoria (documento type=inspection) que originou a manutenção')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->nullOnDelete();
            $table->string('type', 30)->default('corrective')
                ->comment('Tipo de manutenção. Valores: corrective=Corretiva; preventive=Preventiva');
            $table->string('status', 30)->default('open')
                ->comment('Situação da manutenção. Valores típicos: open, in_progress, waiting_parts, completed, cancelled');
            $table->text('description')->nullable()
                ->comment('Descrição do serviço ou defeito a corrigir');
            $table->decimal('cost', 15, 2)->nullable()
                ->comment('Custo total da manutenção. Formato: decimal com 2 casas');
            $table->timestamp('started_at')->nullable()
                ->comment('Data e hora de início da manutenção');
            $table->timestamp('completed_at')->nullable()
                ->comment('Data e hora de conclusão da manutenção');
            $table->timestamps();

            $table->comment('Ordem de manutenção corretiva ou preventiva de ativo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
        Schema::dropIfExists('substitutions');
        Schema::dropIfExists('damages');
        Schema::dropIfExists('inspection_checklists');
    }
};
