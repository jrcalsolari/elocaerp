<?php

use App\Enums\FiscalDocumentType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_templates', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do modelo. Formato: UUID v4');
            $table->string('name')->comment('Nome do modelo de contrato');
            $table->string('type', 30)->default('rental')
                ->comment('Finalidade do modelo (ex.: rental=locação, service=serviço)');
            $table->text('content')->nullable()
                ->comment('Corpo do contrato com placeholders para merge de dados');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('modelo de contrato'));
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Modelos reutilizáveis de contrato comercial');
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do template. Formato: UUID v4');
            $table->string('name')->comment('Nome interno do template de e-mail');
            $table->string('subject')->comment('Assunto padrão do e-mail');
            $table->text('body')->comment('Corpo do e-mail com placeholders');
            $table->string('event', 50)->nullable()
                ->comment('Evento de negócio que dispara o envio (ex.: proposal_sent)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('template de e-mail'));
            $table->timestamps();

            $table->comment('Templates de e-mail transacionais do tenant');
        });

        Schema::create('fiscal_documents', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do documento fiscal. Formato: UUID v4');
            $table->string('type', 30)
                ->comment(ColumnCommentBuilder::forEnum('Tipo do documento fiscal', FiscalDocumentType::class));
            $table->string('status', 30)->default('draft')
                ->comment('Situação do documento (ex.: draft, authorized, cancelled, rejected)');
            $table->string('number', 50)->nullable()->comment('Número sequencial ou externo do documento');
            $table->string('access_key', 44)->nullable()
                ->comment('Chave de acesso da NF-e/NFS-e. Formato: 44 dígitos');
            $table->foreignUuid('parent_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento fiscal pai (ex.: NF complementar)')
                    ->fk('fiscal_documents')
                    ->build())
                ->constrained('fiscal_documents')->nullOnDelete();
            $table->foreignUuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial de origem')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('billing_cycle_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Ciclo de faturamento vinculado')
                    ->fk('billing_cycles')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('partner_id')->nullable()
                ->comment(SchemaComments::partnerId())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial emissora')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->date('issue_date')->nullable()->comment('Data de emissão do documento');
            $table->date('competence_date')->nullable()->comment('Data de competência (serviços/período)');
            $table->date('due_date')->nullable()->comment('Data de vencimento para pagamento');
            $table->decimal('subtotal', 15, 2)->default(0)->comment('Valor bruto antes de impostos');
            $table->decimal('tax_total', 15, 2)->default(0)->comment('Total de impostos destacados');
            $table->decimal('total', 15, 2)->default(0)->comment('Valor total do documento');
            $table->decimal('gross_amount', 15, 2)->default(0)->comment('Valor bruto antes de retenções');
            $table->decimal('withholding_amount', 15, 2)->default(0)->comment('Total de retenções na fonte');
            $table->decimal('net_amount', 15, 2)->default(0)->comment('Valor líquido após retenções');
            $table->string('model', 5)->nullable()->comment('Modelo fiscal (ex.: 55=NF-e, 65=NFC-e)');
            $table->string('series', 10)->nullable()->comment('Série do documento fiscal');
            $table->string('fin_nfe', 5)->nullable()->comment('Finalidade da NF-e (tag finNFe)');
            $table->unsignedTinyInteger('tp_ente_gov')->nullable()
                ->comment('Tipo de ente governamental (compras públicas)');
            $table->unsignedTinyInteger('tp_oper_gov')->nullable()
                ->comment('Tipo de operação com ente governamental');
            $table->json('metadata')->nullable()->comment('Metadados flexíveis do documento');
            $table->json('g_compra_gov')->nullable()->comment('Grupo de compras governamentais (NFe)');
            $table->json('tax_snapshot')->nullable()->comment('Snapshot dos tributos calculados na emissão');
            $table->json('withholdings')->nullable()->comment('Detalhamento das retenções aplicadas');
            $table->json('dps_payload')->nullable()->comment('Payload DPS para NFS-e nacional');
            $table->mediumText('xml_content')->nullable()->comment('XML autorizado ou rascunho do documento');
            $table->string('protocol', 50)->nullable()->comment('Protocolo de autorização da SEFAZ/prefeitura');
            $table->timestamp('authorized_at')->nullable()->comment('Data e hora da autorização fiscal');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'status']);

            $table->comment('Documentos fiscais — NF-e, NFS-e, NFC-e e faturas de locação');
        });

        Schema::create('fiscal_document_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('fiscal_document_id')
                ->comment(ColumnCommentBuilder::make('Documento fiscal pai')
                    ->fk('fiscal_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Produto ou serviço do item')
                    ->fk('products')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('description')->nullable()->comment('Descrição do item na nota');
            $table->decimal('quantity', 15, 4)->default(1)->comment('Quantidade comercial');
            $table->decimal('unit_price', 15, 2)->default(0)->comment('Preço unitário');
            $table->decimal('total', 15, 2)->default(0)->comment('Valor total do item');
            $table->string('cfop', 4)->nullable()->comment('CFOP da operação. Formato: 4 dígitos');
            $table->string('ncm', 10)->nullable()->comment('NCM do produto. Formato: até 8 dígitos');
            $table->string('cst_icms', 10)->nullable()->comment('CST/CSOSN de ICMS');
            $table->string('cst_ibs', 3)->nullable()->comment('CST de IBS/CBS (reforma tributária)');
            $table->string('class_trib', 6)->nullable()->comment('Classificação tributária IBS/CBS');
            $table->string('c_trib_nac', 10)->nullable()->comment('Código tributação nacional (NFS-e)');
            $table->string('u_trib', 10)->nullable()->comment('Unidade tributável');
            $table->decimal('q_trib', 15, 4)->nullable()->comment('Quantidade tributável');
            $table->json('bens_moveis')->nullable()->comment('Grupo de bens móveis (locação)');
            $table->timestamps();

            $table->comment('Itens de documentos fiscais');
        });

        Schema::create('fiscal_document_taxes', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('fiscal_document_item_id')
                ->comment(ColumnCommentBuilder::make('Item fiscal vinculado')
                    ->fk('fiscal_document_items')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('tax_code', 10)->comment('Código do imposto (ex.: ICMS, ISS, PIS)');
            $table->decimal('base_amount', 15, 2)->default(0)->comment('Base de cálculo');
            $table->decimal('rate', 8, 4)->default(0)->comment('Alíquota percentual');
            $table->decimal('amount', 15, 2)->default(0)->comment('Valor do imposto');
            $table->json('groups')->nullable()->comment('Detalhamento por grupo tributário');
            $table->timestamps();

            $table->comment('Impostos calculados por item fiscal');
        });

        Schema::create('fiscal_document_events', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('fiscal_document_id')
                ->comment(ColumnCommentBuilder::make('Documento fiscal vinculado')
                    ->fk('fiscal_documents')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('event_type', 30)->comment('Tipo do evento (ex.: cancelamento, carta_correcao)');
            $table->string('status', 30)->default('pending')
                ->comment('Situação do evento (ex.: pending, authorized, rejected)');
            $table->string('protocol', 50)->nullable()->comment('Protocolo de registro do evento');
            $table->mediumText('xml_content')->nullable()->comment('XML do evento fiscal');
            $table->json('metadata')->nullable()->comment('Metadados adicionais do evento');
            $table->timestamps();

            $table->comment('Eventos fiscais vinculados a documentos (cancelamento, CC-e, etc.)');
        });

        Schema::create('esignature_batches', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do lote. Formato: UUID v4');
            $table->foreignUuid('commercial_document_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Documento comercial a assinar')
                    ->fk('commercial_documents')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('provider', 30)->default('clicksign')
                ->comment('Provedor de assinatura eletrônica (ex.: clicksign)');
            $table->string('status', 30)->default('pending')
                ->comment('Situação do lote (ex.: pending, sent, completed, cancelled)');
            $table->string('external_id')->nullable()->comment('Identificador do lote no provedor externo');
            $table->json('signers')->nullable()->comment('Lista de signatários e status individual');
            $table->timestamp('sent_at')->nullable()->comment('Data e hora de envio ao provedor');
            $table->timestamp('completed_at')->nullable()->comment('Data e hora de conclusão das assinaturas');
            $table->timestamps();

            $table->comment('Lotes de assinatura eletrônica de contratos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esignature_batches');
        Schema::dropIfExists('fiscal_document_events');
        Schema::dropIfExists('fiscal_document_taxes');
        Schema::dropIfExists('fiscal_document_items');
        Schema::dropIfExists('fiscal_documents');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('contract_templates');
    }
};
