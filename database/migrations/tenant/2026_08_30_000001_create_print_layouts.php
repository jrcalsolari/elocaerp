<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_layouts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do modelo de layout de impressão');
            $table->string('document_type', 32)->comment('Tipo de documento. Enum: invoice; receipt; fiscal; boleto; carne; quotation; proposal; rental; sale; purchase_order; service_order; contract');
            $table->string('paper_preset', 32)->default('a4')->comment('Preset de papel. Enum: a4; a5; letter; oficio; custom');
            $table->decimal('page_width_mm', 8, 2)->default(210)->comment('Largura da folha em milímetros');
            $table->decimal('page_height_mm', 8, 2)->default(297)->comment('Altura da folha em milímetros');
            $table->string('orientation', 16)->default('portrait')->comment('Orientação. Enum: portrait; landscape');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('o layout'));
            $table->boolean('is_default')->default(false)->comment('Indica se este é o layout padrão do tipo no tenant');
            $table->boolean('is_system')->default(false)->comment('Layout semeado pelo sistema; não pode ser excluído se for o único');
            $table->json('design')->comment('Documento visual JSON v1 (página, header/footer, blocos)');
            $table->timestamps();
            $table->softDeletes()->comment(SchemaComments::DELETED_AT);

            $table->index(['document_type', 'active']);
            $table->index(['document_type', 'is_default']);
        });

        Schema::table('print_layouts', function (Blueprint $table) {
            $table->comment('Modelos de layout de impressão de documentos (studio tipo Word)');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_layouts');
    }
};
