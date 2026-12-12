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
        Schema::create('automation_filter_shortcuts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do atalho exibido no construtor e no fluxo');
            $table->string('description', 500)->nullable()->comment('Descrição curta do critério');
            $table->string('scope', 64)->comment('Chave da tabela/entidade (AutomationFilterScopeRegistry)');
            $table->string('kind', 20)->comment('flags (presets customizados) ou fields (filtro por campos)');
            $table->text('tql')->nullable()->comment('Expressão de campos quando kind=fields');
            $table->json('filter')->nullable()->comment('Flags de filtro quando kind=flags');
            $table->string('preset_match', 8)->default('any')->comment('any (OU) ou all (E) para várias flags');
            $table->uuid('created_by')->nullable()->comment(ColumnCommentBuilder::make('Usuário criador')->fk('users')->build());
            $table->timestamps();
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_filter_shortcuts');
    }
};
