<?php

use App\Enums\EntityType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 50)
                ->comment(ColumnCommentBuilder::forEnum('Entidade alvo do status', EntityType::class));
            $table->string('key', 50)->comment('Chave técnica do status (ex.: draft, active)');
            $table->string('label')->comment('Rótulo exibido ao usuário');
            $table->string('color', 20)->nullable()->comment('Cor do badge na interface');
            $table->boolean('is_default')->default(false)
                ->comment('Indica status padrão para novos registros da entidade');
            $table->boolean('is_active')->default(true)
                ->comment('Indica se o status está disponível no catálogo');
            $table->unsignedSmallInteger('sort_order')->default(0)
                ->comment('Ordem de exibição na interface');
            $table->timestamps();

            $table->unique(['entity_type', 'key']);

            $table->comment('Catálogo configurável de status por entidade');
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 50)
                ->comment(ColumnCommentBuilder::forEnum('Entidade que recebe o campo customizado', EntityType::class));
            $table->string('key', 100)->comment('Chave técnica do campo (alpha_dash)');
            $table->string('label')->comment('Rótulo exibido ao usuário');
            $table->string('type', 30)
                ->comment('Tipo do campo (ex.: text, number, date, select, boolean)');
            $table->json('options')->nullable()
                ->comment('Opções para campos select/multiselect');
            $table->json('rules')->nullable()->comment('Regras de validação Laravel');
            $table->string('group')->nullable()->comment('Grupo de agrupamento na interface');
            $table->unsignedSmallInteger('sort_order')->default(0)
                ->comment('Ordem de exibição na interface');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('campo customizado'));
            $table->timestamps();

            $table->unique(['entity_type', 'key']);

            $table->comment('Definições de campos customizados (EAV) por entidade');
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 50)
                ->comment(ColumnCommentBuilder::forEnum('Tipo da entidade dona do valor', EntityType::class));
            $table->uuid('entity_id')->comment('Identificador do registro da entidade');
            $table->foreignUuid('custom_field_definition_id')
                ->comment(ColumnCommentBuilder::make('Definição do campo customizado')
                    ->fk('custom_field_definitions')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->json('value')->nullable()->comment('Valor armazenado do campo customizado');
            $table->timestamps();

            $table->unique(['entity_type', 'entity_id', 'custom_field_definition_id'], 'cfv_entity_field_unique');
            $table->index(['entity_type', 'entity_id']);

            $table->comment('Valores de campos customizados por registro');
        });

        Schema::create('field_sets', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do conjunto de campos');
            $table->string('entity_type', 50)
                ->comment(ColumnCommentBuilder::forEnum('Entidade alvo do conjunto', EntityType::class));
            $table->json('conditions')->nullable()
                ->comment('Condições para exibir o conjunto (ex.: type=pj)');
            $table->json('field_ids')->nullable()
                ->comment('Lista de IDs de custom_field_definitions incluídos');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('conjunto de campos'));
            $table->timestamps();

            $table->comment('Conjuntos condicionais de campos customizados');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_sets');
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('status_definitions');
    }
};
