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
        Schema::create('product_suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto fornecido')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('partner_id')
                ->comment(ColumnCommentBuilder::make('Fornecedor do produto')
                    ->fk('partners')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('supplier_sku')->nullable()->comment('Código SKU do produto no catálogo do fornecedor');
            $table->decimal('cost_price', 15, 2)->nullable()->comment('Preço de custo negociado com o fornecedor');
            $table->integer('lead_time_days')->nullable()->comment('Prazo de entrega estimado em dias');
            $table->boolean('is_primary')->default(false)->comment('Indica fornecedor principal do produto');
            $table->timestamps();
            $table->unique(['product_id', 'partner_id']);

            $table->comment('Relação produto-fornecedor com preço e prazo de reposição');
        });

        Schema::create('product_bom_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto composto (kit ou montagem)')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('component_product_id')
                ->comment(ColumnCommentBuilder::make('Componente que compõe o produto')
                    ->fk('products')
                    ->build())
                ->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 15, 4)->default(1)->comment('Quantidade do componente por unidade do produto');
            $table->string('unit')->nullable()->comment('Unidade de medida do componente na composição');
            $table->timestamps();

            $table->comment('Lista de materiais (BOM) — componentes de kits e composições');
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()->comment('Identificador público do anexo. Formato: UUID v4');
            $table->string('attachable_type')->comment('Classe do registro dono do anexo (polimórfico)');
            $table->uuid('attachable_id')->comment('Identificador do registro dono do anexo (polimórfico)');
            $table->index(['attachable_type', 'attachable_id']);
            $table->string('disk')->default('local')->comment('Disco de armazenamento Laravel (ex.: local, s3)');
            $table->string('path')->comment('Caminho relativo do arquivo no disco');
            $table->string('filename')->comment('Nome original do arquivo para download');
            $table->string('collection')->default('default')->comment('Coleção lógica do anexo (ex.: default, photos, manuals)');
            $table->string('mime_type')->nullable()->comment('Tipo MIME do arquivo');
            $table->unsignedBigInteger('size')->nullable()->comment('Tamanho do arquivo em bytes');
            $table->timestamps();

            $table->comment('Anexos polimórficos vinculados a produtos, parceiros e outros registros');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('product_bom_items');
        Schema::dropIfExists('product_suppliers');
    }
};
