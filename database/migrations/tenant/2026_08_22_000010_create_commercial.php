<?php

use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto base da variante')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('sku', 50)->nullable()
                ->comment('SKU específico da variante (quando difere do produto pai)');
            $table->string('name')->comment('Nome descritivo da variante (ex.: cor, tamanho, modelo)');
            $table->json('attributes')->nullable()
                ->comment('Atributos estruturados da variante (cor, voltagem, capacidade, etc.)');
            $table->decimal('sale_price', 15, 2)->nullable()
                ->comment('Preço de venda sugerido da variante. Formato: decimal com 2 casas');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('variante de produto'));
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Variantes de produto com atributos e preço próprios');
        });

        Schema::create('price_tables', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da tabela de preços. Formato: UUID v4');
            $table->string('name')->comment('Nome da tabela de preços (ex.: Tabela padrão, Cliente VIP)');
            $table->string('currency', 3)->default('BRL')
                ->comment('Moeda dos preços. Formato: código ISO 4217 (ex.: BRL)');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('tabela de preços'));
            $table->date('valid_from')->nullable()
                ->comment('Data de início de vigência da tabela');
            $table->date('valid_until')->nullable()
                ->comment('Data de fim de vigência da tabela');
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Tabela de preços comercial com vigência e moeda');
        });

        Schema::create('price_table_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('price_table_id')
                ->comment(ColumnCommentBuilder::make('Tabela de preços à qual o item pertence')
                    ->fk('price_tables')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto precificado')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_variant_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Variante específica precificada')
                    ->fk('product_variants')
                    ->extra('Nulo quando o preço vale para o produto sem variante')
                    ->build())
                ->constrained('product_variants')->nullOnDelete();
            $table->decimal('unit_price', 15, 2)
                ->comment('Preço unitário na tabela. Formato: decimal com 2 casas');
            $table->decimal('min_quantity', 15, 4)->default(1)
                ->comment('Quantidade mínima para aplicar este preço');
            $table->timestamps();

            $table->unique(['price_table_id', 'product_id', 'product_variant_id'], 'price_table_product_variant_unique');
            $table->comment('Itens de preço por produto/variante em uma tabela comercial');
        });

        Schema::create('commercial_documents', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do documento. Formato: UUID v4');
            $table->string('type', 30)
                ->comment(ColumnCommentBuilder::forEnum('Tipo do documento comercial', CommercialDocumentType::class));
            $table->string('status', 30)->default('draft')
                ->comment(ColumnCommentBuilder::make('Situação do documento comercial')
                    ->enum(CommercialDocumentStatus::class)
                    ->extra('Locações (type=rental) usam estados adicionais de workflow (ex.: signed, reserved, active, partially_shipped)')
                    ->ref(CommercialDocumentStatus::class)
                    ->build());
            $table->string('number', 50)->nullable()
                ->comment('Número sequencial ou código do documento (ex.: proposta, locação)');
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial emissora ou responsável pelo documento')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('price_table_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Tabela de preços aplicada ao documento')
                    ->fk('price_tables')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('parent_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial de origem (conversão ou revisão)')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->nullOnDelete();
            $table->foreignUuid('origin_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial de origem operacional (ex.: locação de uma reserva ou envio)')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->nullOnDelete();
            $table->foreignUuid('predecessor_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento operacional anterior na cadeia (ex.: envio do retorno, retorno da vistoria)')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained('commercial_documents')->nullOnDelete();
            $table->foreignUuid('asset_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ativo patrimonial vinculado ao documento')
                    ->fk('assets')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->date('issue_date')->nullable()
                ->comment('Data de emissão do documento');
            $table->date('valid_until')->nullable()
                ->comment('Data limite de validade (propostas, orçamentos)');
            $table->date('start_date')->nullable()
                ->comment('Data de início da vigência ou locação');
            $table->date('end_date')->nullable()
                ->comment('Data de término da vigência ou locação');
            $table->date('scheduled_date')->nullable()
                ->comment('Data prevista para execução operacional (envio, retorno)');
            $table->timestamp('occurred_at')->nullable()
                ->comment('Data e hora de efetivação operacional (envio, retorno ou conclusão da vistoria)');
            $table->string('commitment_type', 30)->nullable()
                ->comment(ColumnCommentBuilder::forEnum('Tipo de compromisso (reserva). Valores: reservation, allocation, rental', CommitmentType::class));
            $table->string('availability_type', 30)->nullable()
                ->comment(ColumnCommentBuilder::forEnum('Disponibilidade bloqueada (reserva)', AvailabilityType::class));
            $table->decimal('operational_quantity', 15, 4)->nullable()
                ->comment('Quantidade operacional no cabeçalho (reserva quantitativa). Formato: decimal com até 4 casas');
            $table->uuid('inspector_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Usuário inspetor (vistoria)')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->foreignUuid('reservation_product_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Produto comprometido na reserva (modo quantidade)')
                    ->fk('products')
                    ->build())
                ->constrained('products')->nullOnDelete();
            $table->decimal('subtotal', 15, 2)->default(0)
                ->comment('Subtotal antes de descontos e frete. Formato: decimal com 2 casas');
            $table->decimal('discount', 15, 2)->default(0)
                ->comment('Valor total de desconto incondicional. Formato: decimal com 2 casas');
            $table->decimal('freight_amount', 15, 2)->default(0)
                ->comment('Valor do frete. Formato: decimal com 2 casas');
            $table->string('mod_frete', 5)->nullable()
                ->comment('Modalidade de frete (NFe modFrete). Formato: 0=Contratação remetente; 1=Contratação destinatário; 2=Terceiros; 9=Sem frete');
            $table->decimal('total', 15, 2)->default(0)
                ->comment('Valor total do documento. Formato: decimal com 2 casas');
            $table->text('notes')->nullable()
                ->comment('Observações gerais do documento');
            $table->json('metadata')->nullable()
                ->comment('Metadados extensíveis do documento (campos customizados, integrações)');
            $table->string('public_process_number', 50)->nullable()
                ->comment('Número do processo licitatório (compras públicas)');
            $table->string('public_contract_number', 50)->nullable()
                ->comment('Número do contrato administrativo (compras públicas)');
            $table->string('commitment_number', 50)->nullable()
                ->comment('Número da nota de empenho ou compromisso orçamentário');
            $table->string('purchase_order_number', 50)->nullable()
                ->comment('Número do pedido de compra do cliente');
            $table->boolean('labor_assignment')->default(false)
                ->comment('Indica cessão de mão de obra vinculada ao documento');
            $table->boolean('presencial_dispensa_licitacao')->default(false)
                ->comment('Indica dispensa de licitação presencial (compras públicas)');
            $table->uuid('created_by')->nullable()
                ->comment(ColumnCommentBuilder::make('Usuário que criou o documento')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'status']);
            $table->comment('Documento comercial unificado — negociação, proposta, locação, venda, etc.');
        });

        Schema::create('commercial_document_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial pai do item')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Produto do item')
                    ->fk('products')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('product_variant_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Variante do produto no item')
                    ->fk('product_variants')
                    ->build())
                ->constrained('product_variants')->nullOnDelete();
            $table->string('description')->nullable()
                ->comment('Descrição livre do item (quando difere do cadastro de produto)');
            $table->decimal('quantity', 15, 4)->default(1)
                ->comment('Quantidade do item. Formato: decimal com até 4 casas');
            $table->decimal('unit_price', 15, 2)->default(0)
                ->comment('Preço unitário do item. Formato: decimal com 2 casas');
            $table->decimal('discount', 15, 2)->default(0)
                ->comment('Desconto do item. Formato: decimal com 2 casas');
            $table->decimal('total', 15, 2)->default(0)
                ->comment('Total do item (quantidade × preço − desconto). Formato: decimal com 2 casas');
            $table->unsignedSmallInteger('sort_order')->default(0)
                ->comment('Ordem de exibição do item na listagem do documento');
            $table->foreignUuid('asset_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ativo patrimonial do item (envio, retorno, reserva)')
                    ->fk('assets')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('condition', 30)->nullable()
                ->comment('Condição física do item operacional (ex.: ok, damaged, missing)');
            $table->timestamps();

            $table->comment('Itens de linha de um documento comercial');
        });

        Schema::create('commercial_document_parties', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial vinculado')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('partner_id')
                ->comment(SchemaComments::partnerId())
                ->constrained()->cascadeOnDelete();
            $table->string('role', 30)
                ->comment('Papel do parceiro no documento. Valores típicos: customer, client, supplier, carrier');
            $table->timestamps();

            $table->unique(['commercial_document_id', 'partner_id', 'role'], 'doc_party_role_unique');
            $table->comment('Partes envolvidas no documento comercial (cliente, fornecedor, etc.)');
        });

        Schema::create('billing_cycles', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('commercial_document_id')
                ->comment(ColumnCommentBuilder::make('Documento comercial (locação) faturado no ciclo')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('cycle_number')->default(1)
                ->comment('Número sequencial do ciclo de faturamento dentro da locação');
            $table->date('period_start')
                ->comment('Data de início do período faturado');
            $table->date('period_end')
                ->comment('Data de fim do período faturado');
            $table->date('due_date')->nullable()
                ->comment('Data de vencimento do ciclo');
            $table->decimal('amount', 15, 2)->default(0)
                ->comment('Valor a faturar no ciclo. Formato: decimal com 2 casas');
            $table->string('status', 30)->default('pending')
                ->comment('Situação do ciclo. Valores: pending=Pendente; invoiced=Faturado');
            $table->timestamps();

            $table->comment('Ciclo de faturamento recorrente de locação');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('billing_cycles');
        Schema::dropIfExists('commercial_document_parties');
        Schema::dropIfExists('commercial_document_items');
        Schema::dropIfExists('commercial_documents');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('price_table_items');
        Schema::dropIfExists('price_tables');
    }
};
