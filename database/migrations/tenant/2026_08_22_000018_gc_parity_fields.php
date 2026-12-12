<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('website')->nullable()->after('whatsapp')
                ->comment('Site institucional ou página do parceiro');
            $table->string('fax', 20)->nullable()->after('website')
                ->comment('Segundo telefone fixo ou adicional (renomeado para phone_2). Formato: apenas dígitos');
            $table->string('state_registration', 20)->nullable()->after('document')
                ->comment('Inscrição estadual (IE) para contribuintes ICMS');
            $table->string('municipal_registration', 20)->nullable()->after('state_registration')
                ->comment('Inscrição municipal (IM) para ISS');
            $table->string('identity_document', 20)->nullable()->after('municipal_registration')
                ->comment('RG ou documento de identidade (PF)');
            $table->string('icms_taxpayer_type', 30)->nullable()->after('identity_document')
                ->comment('Classificação do contribuinte ICMS para emissão fiscal');
            $table->boolean('allow_credit_exceed')->default(false)->after('credit_limit')
                ->comment('Permite ultrapassar o limite de crédito em vendas/locações');
            $table->text('internal_notes')->nullable()->after('classification')
                ->comment('Observações internas visíveis apenas à equipe');
            $table->text('public_notes')->nullable()->after('internal_notes')
                ->comment('Observações visíveis em documentos comerciais');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('gtin', 14)->nullable()->after('sku')
                ->comment('GTIN/EAN do produto para NF-e. Formato: até 14 dígitos');
            $table->string('ncm', 8)->nullable()->after('unit')
                ->comment('Código NCM legado (substituído por ncm_id). Formato: 8 dígitos');
            $table->string('cest', 7)->nullable()->after('ncm')
                ->comment('Código CEST para substituição tributária. Formato: 7 dígitos');
            $table->string('origin', 1)->nullable()->after('cest')
                ->comment('Origem da mercadoria conforme tabela ICMS (0 a 8)');
            $table->string('fci', 36)->nullable()->after('origin')
                ->comment('Ficha de Conteúdo de Importação (FCI) quando origem exige');
            $table->string('tax_benefit_code', 20)->nullable()->after('fci')
                ->comment('Código de benefício fiscal estadual (cBenef)');
            $table->decimal('weight', 12, 4)->nullable()->after('tax_benefit_code')
                ->comment('Peso bruto em kg para transporte e NF-e');
            $table->decimal('height', 12, 4)->nullable()->after('weight')
                ->comment('Altura da embalagem em metros');
            $table->decimal('width', 12, 4)->nullable()->after('height')
                ->comment('Largura da embalagem em metros');
            $table->decimal('length', 12, 4)->nullable()->after('width')
                ->comment('Comprimento da embalagem em metros');
            $table->decimal('stock_min', 15, 4)->nullable()->after('length')
                ->comment('Estoque mínimo para alerta de reposição');
            $table->decimal('stock_max', 15, 4)->nullable()->after('stock_min')
                ->comment('Estoque máximo recomendado');
            $table->decimal('accessory_cost', 15, 2)->nullable()->after('cost_price')
                ->comment('Custo de acessórios inclusos na locação ou venda');
            $table->decimal('other_costs', 15, 2)->nullable()->after('accessory_cost')
                ->comment('Outros custos indiretos alocados ao produto');
            $table->decimal('commission_percent', 8, 2)->nullable()->after('other_costs')
                ->comment('Percentual de comissão sobre vendas/locações');
            $table->string('sale_unit', 10)->nullable()->after('unit')
                ->comment('Unidade de venda quando difere da unidade de estoque');
            $table->decimal('unit_conversion_factor', 15, 6)->nullable()->after('sale_unit')
                ->comment('Fator de conversão entre unidade de estoque e unidade de venda');
            $table->boolean('tracks_stock')->default(true)->after('is_service')
                ->comment('Controla saldo de estoque para este produto');
            $table->boolean('enable_nf')->default(true)->after('tracks_stock')
                ->comment('Permite emissão de documento fiscal para o produto');
            $table->boolean('has_variations')->default(false)->after('enable_nf')
                ->comment('Produto possui variações (cor, tamanho, etc.)');
            $table->boolean('has_composition')->default(false)->after('has_variations')
                ->comment('Produto é composto por outros itens (BOM/kit)');
            $table->boolean('sold_separately')->default(true)->after('has_composition')
                ->comment('Pode ser vendido ou locado isoladamente');
            $table->boolean('pdv_enabled')->default(false)->after('sold_separately')
                ->comment('Disponível no ponto de venda (PDV)');
            $table->boolean('civil_construction')->default(false)->after('pdv_enabled')
                ->comment('Vinculado a obra de construção civil (REINF/ISS)');
            $table->decimal('iss_rate', 8, 4)->nullable()->after('civil_construction')
                ->comment('Alíquota ISS específica do produto/serviço (%)');
            $table->decimal('pis_rate', 8, 4)->nullable()->after('iss_rate')
                ->comment('Alíquota PIS específica do produto (%)');
            $table->decimal('cofins_rate', 8, 4)->nullable()->after('pis_rate')
                ->comment('Alíquota COFINS específica do produto (%)');
            $table->decimal('csll_rate', 8, 4)->nullable()->after('cofins_rate')
                ->comment('Alíquota CSLL retida na fonte (%)');
            $table->decimal('ir_rate', 8, 4)->nullable()->after('csll_rate')
                ->comment('Alíquota IR retida na fonte (%)');
            $table->decimal('inss_rate', 8, 4)->nullable()->after('ir_rate')
                ->comment('Alíquota INSS retida na fonte (%)');
        });

        Schema::create('contact_types', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do tipo de contato (ex.: Comercial, Financeiro)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('tipo de contato'));
            $table->timestamps();

            $table->comment('Catálogo de tipos/funções de contato do tenant');
        });

        Schema::create('address_types', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do tipo de endereço (ex.: Principal, Cobrança, Entrega)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('tipo de endereço'));
            $table->timestamps();

            $table->comment('Catálogo de finalidades de endereço do tenant');
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 10)->comment('Sigla da unidade de medida (ex.: UN, PC, HR)');
            $table->string('name')->comment('Nome por extenso da unidade (ex.: Unidade, Peça, Hora)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('unidade de medida'));
            $table->timestamps();

            $table->unique('code');
            $table->comment('Catálogo de unidades de medida para produtos');
        });

        Schema::create('product_labels', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da etiqueta ou tag de classificação');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('etiqueta'));
            $table->timestamps();

            $table->comment('Catálogo de etiquetas/tags para agrupamento de produtos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_labels');
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('address_types');
        Schema::dropIfExists('contact_types');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'gtin', 'ncm', 'cest', 'origin', 'fci', 'tax_benefit_code',
                'weight', 'height', 'width', 'length', 'stock_min', 'stock_max',
                'accessory_cost', 'other_costs', 'commission_percent', 'sale_unit',
                'unit_conversion_factor', 'tracks_stock', 'enable_nf', 'has_variations',
                'has_composition', 'sold_separately', 'pdv_enabled', 'civil_construction',
                'iss_rate', 'pis_rate', 'cofins_rate', 'csll_rate', 'ir_rate', 'inss_rate',
            ]);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn([
                'website', 'fax', 'state_registration', 'municipal_registration',
                'identity_document', 'icms_taxpayer_type', 'allow_credit_exceed',
                'internal_notes', 'public_notes',
            ]);
        });
    }
};
