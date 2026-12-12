<?php

use App\Enums\ConstrutorRenderMode;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('construtor_pages', function (Blueprint $table) {
            $table->string('render_mode', 20)->default('codegen')->after('schema')
                ->comment(ColumnCommentBuilder::forEnum('Modo de renderização da página', ConstrutorRenderMode::class));
        });

        Schema::create('construtor_page_files', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('page_id')
                ->comment(ColumnCommentBuilder::make('Página do construtor de telas vinculada')
                    ->fk('construtor_pages')
                    ->build())
                ->constrained('construtor_pages')->cascadeOnDelete();
            $table->string('path')->comment('Caminho relativo do arquivo gerado');
            $table->longText('content')->comment('Conteúdo fonte do arquivo (React/JS)');
            $table->string('hash', 64)->comment('Hash do conteúdo para detecção de alterações');
            $table->timestamps();

            $table->unique(['page_id', 'path']);

            $table->comment('Arquivos gerados por codegen para páginas do construtor de telas');
        });

        Schema::table('construtor_page_versions', function (Blueprint $table) {
            $table->json('files_snapshot')->nullable()->after('patch')
                ->comment('Snapshot dos arquivos gerados nesta versão');
        });
    }

    public function down(): void
    {
        Schema::table('construtor_page_versions', function (Blueprint $table) {
            $table->dropColumn('files_snapshot');
        });

        Schema::dropIfExists('construtor_page_files');

        Schema::table('construtor_pages', function (Blueprint $table) {
            $table->dropColumn('render_mode');
        });
    }
};
