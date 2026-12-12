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
        Schema::table('partners', function (Blueprint $table) {
            if (! Schema::hasColumn('partners', 'birth_date')) {
                $table->date('birth_date')->nullable()->after('identity_document')
                    ->comment('Data de nascimento do parceiro (PF) para relatório de aniversariantes');
            }
        });

        if (! Schema::hasTable('document_status_intervals')) {
            Schema::create('document_status_intervals', function (Blueprint $table) {
                $table->uuid('id')->primary()->comment(SchemaComments::PK);
                $table->foreignUuid('commercial_document_id')
                    ->comment(ColumnCommentBuilder::make('Documento comercial vinculado')
                        ->fk('commercial_documents')
                        ->build())
                    ->constrained()->cascadeOnDelete();
                $table->string('status', 60)
                    ->comment('Situação do intervalo (status_definitions ou enum)');
                $table->timestamp('entered_at')->comment('Entrada na situação');
                $table->timestamp('exited_at')->nullable()
                    ->comment('Saída da situação (nulo = intervalo aberto)');
                $table->unsignedInteger('duration_seconds')->nullable()
                    ->comment('Duração em segundos ao fechar o intervalo');
                $table->uuid('entered_by_user_id')->nullable()
                    ->comment(ColumnCommentBuilder::make('Usuário que iniciou o intervalo')
                        ->logicalFk('users', 'id')
                        ->build());
                $table->timestamps();

                $table->index(['commercial_document_id', 'exited_at']);
                $table->comment('Histórico de tempo por situação em documentos comerciais/OS');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_status_intervals');

        Schema::table('partners', function (Blueprint $table) {
            if (Schema::hasColumn('partners', 'birth_date')) {
                $table->dropColumn('birth_date');
            }
        });
    }
};
