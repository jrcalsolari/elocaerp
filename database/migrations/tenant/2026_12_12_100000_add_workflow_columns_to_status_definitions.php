<?php

use App\Enums\StatusCategory;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Situações inteligentes (fase expand): cada situação aponta para um estado base do módulo
 * (definido no código em App\Support\Status\Modules) e guarda comportamentos configuráveis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->string('base_status', 60)->nullable()->after('key')
                ->comment(ColumnCommentBuilder::make('Estado base do sistema que esta situação representa (chave gravada em status dos registros)')
                    ->ref(StatusModuleRegistry::class)
                    ->build());
            $table->string('category', 20)->nullable()->after('base_status')
                ->comment(ColumnCommentBuilder::forEnum('Categoria universal da situação, herdada do estado base', StatusCategory::class));
            $table->boolean('is_system')->default(false)->after('category')
                ->comment('Situação criada pelo sistema para um estado base; não pode ser excluída nem trocar de base');
            $table->boolean('is_base_default')->default(false)->after('is_system')
                ->comment('Situação usada quando o sistema leva o registro a este estado base');
            $table->boolean('is_initial')->default(false)->after('is_base_default')
                ->comment('Situação inicial dos novos registros do módulo (uma por módulo)');
            $table->boolean('needs_review')->default(false)->after('is_initial')
                ->comment('Situação criada antes do estado base existir; o administrador precisa confirmar o que ela representa');
            $table->json('behaviors')->nullable()->after('needs_review')
                ->comment('Comportamentos configurados da situação (chave => valor), validados pelo módulo de situação');
            $table->string('description', 255)->nullable()->after('label')
                ->comment('Texto de ajuda exibido no tooltip da situação e no menu de transição');
            $table->string('icon', 60)->nullable()->after('color')
                ->comment('Nome do ícone exibido junto ao rótulo da situação');

            $table->index(['entity_type', 'base_status'], 'status_definitions_entity_base_index');
            $table->index(['entity_type', 'is_initial'], 'status_definitions_entity_initial_index');
        });
    }

    public function down(): void
    {
        Schema::table('status_definitions', function (Blueprint $table) {
            $table->dropIndex('status_definitions_entity_base_index');
            $table->dropIndex('status_definitions_entity_initial_index');
            $table->dropColumn([
                'base_status', 'category', 'is_system', 'is_base_default', 'is_initial',
                'needs_review', 'behaviors', 'description', 'icon',
            ]);
        });
    }
};
