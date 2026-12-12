<?php

use App\Enums\TaxRegime;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_cfops', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 4)->unique()->comment('Código CFOP. Formato: 4 dígitos');
            $table->string('description')->comment('Descrição da operação fiscal');
            $table->string('direction', 10)->default('outbound')
                ->comment('Sentido da operação. Enum: outbound=Saída; inbound=Entrada');
            $table->string('operation_type', 30)->default('other')
                ->comment('Tipo operacional. Enum: sale=Venda; rental=Locação; comodato=Comodato; other=Outros');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('CFOP'));
            $table->timestamps();

            $table->comment('Catálogo de CFOPs (Código Fiscal de Operações e Prestações)');
        });

        Schema::create('fiscal_municipalities', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('ibge_code', 7)->unique()->comment('Código IBGE do município. Formato: 7 dígitos');
            $table->string('name')->comment('Nome oficial do município');
            $table->string('state_code', 2)->comment('UF do município. Formato: sigla com 2 letras');
            $table->timestamps();

            $table->comment('Catálogo de municípios brasileiros (código IBGE)');
        });

        Schema::create('fiscal_lc116_services', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 10)->unique()->comment('Código do serviço na LC 116/2003');
            $table->string('description')->comment('Descrição do serviço na lista LC 116');
            $table->boolean('pcr_applicable')->default(false)
                ->comment('Sujeito ao PCR — Programa de Conformidade de Recolhimento');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('serviço LC 116'));
            $table->timestamps();

            $table->comment('Catálogo de serviços da Lei Complementar 116/2003');
        });

        Schema::create('fiscal_cst_ibs_cbs', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 3)->unique()->comment('Código CST IBS/CBS. Formato: 3 dígitos');
            $table->string('description')->comment('Descrição da situação tributária IBS/CBS');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('CST IBS/CBS'));
            $table->timestamps();

            $table->comment('Catálogo de CST para IBS/CBS na reforma tributária');
        });

        Schema::create('fiscal_class_trib', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 6)->unique()->comment('Código da classificação tributária. Formato: 6 dígitos');
            $table->string('cst_code', 3)->comment('CST IBS/CBS associado à classificação');
            $table->string('description')->comment('Descrição da classificação tributária');
            $table->string('lc214_article', 20)->nullable()->comment('Artigo da LC 214/2025 que fundamenta a classificação');
            $table->decimal('ibs_reduction_percent', 8, 4)->nullable()->comment('Percentual de redução IBS permitido (%)');
            $table->decimal('cbs_reduction_percent', 8, 4)->nullable()->comment('Percentual de redução CBS permitido (%)');
            $table->json('indicators')->nullable()->comment('Indicadores fiscais adicionais em JSON');
            $table->date('valid_from')->nullable()->comment('Data de início de vigência da classificação');
            $table->date('valid_until')->nullable()->comment('Data de fim de vigência da classificação');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('classificação tributária'));
            $table->timestamps();

            $table->comment('Classificações tributárias IBS/CBS conforme LC 214/2025');
        });

        Schema::create('fiscal_ctrib_nac', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 10)->unique()->comment('Código cTribNac da NFSe nacional');
            $table->string('description')->comment('Descrição do código tributário nacional');
            $table->string('group_xml', 30)->nullable()->comment('Grupo XML correspondente na NFSe nacional');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('cTribNac'));
            $table->timestamps();

            $table->comment('Catálogo cTribNac — códigos tributários nacionais para NFSe');
        });

        Schema::create('fiscal_in1234_withholding_lines', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('revenue_code', 10)->comment('Código de receita da retenção (IN RFB 1234)');
            $table->string('description')->comment('Descrição da linha de retenção federal');
            $table->decimal('ir_rate', 8, 4)->default(0)->comment('Alíquota IR retida (%)');
            $table->decimal('csll_rate', 8, 4)->default(0)->comment('Alíquota CSLL retida (%)');
            $table->decimal('cofins_rate', 8, 4)->default(0)->comment('Alíquota COFINS retida (%)');
            $table->decimal('pis_rate', 8, 4)->default(0)->comment('Alíquota PIS retida (%)');
            $table->decimal('total_rate', 8, 4)->default(0)->comment('Alíquota total de retenção (%)');
            $table->string('line_key', 50)->unique()->comment('Chave interna única da linha de retenção');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('linha de retenção'));
            $table->timestamps();

            $table->comment('Linhas de retenção federal conforme IN RFB 1234');
        });

        Schema::create('fiscal_legal_natures', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 10)->unique()->comment('Código da natureza jurídica (Receita Federal)');
            $table->string('description')->comment('Descrição da natureza jurídica');
            $table->boolean('is_public_law')->default(false)->comment('Entidade de direito público');
            $table->boolean('is_public_company')->default(false)->comment('Empresa pública ou economia mista');
            $table->string('public_sphere', 20)->nullable()
                ->comment('Esfera pública legada. Enum: nenhum=Privado; uniao=União; estado=Estado; municipio=Município');
            $table->unsignedTinyInteger('tp_ente_gov')->nullable()
                ->comment('Tipo de ente governamental (NFe). Enum: 1=União; 2=Estado; 3=DF; 4=Município');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('natureza jurídica'));
            $table->timestamps();

            $table->comment('Catálogo de naturezas jurídicas da Receita Federal');
        });

        Schema::create('fiscal_rate_calendar', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->unsignedSmallInteger('year')->comment('Ano-calendário das alíquotas');
            $table->decimal('cbs_rate', 8, 4)->default(0)->comment('Alíquota CBS vigente no ano (%)');
            $table->decimal('ibs_state_rate', 8, 4)->default(0)->comment('Alíquota IBS estadual vigente no ano (%)');
            $table->decimal('ibs_municipal_rate', 8, 4)->default(0)->comment('Alíquota IBS municipal vigente no ano (%)');
            $table->decimal('gov_reducer_percent', 8, 4)->nullable()
                ->comment('Redutor para entes governamentais (%)');
            $table->json('settings')->nullable()->comment('Parâmetros adicionais do calendário em JSON');
            $table->timestamps();
            $table->unique('year');

            $table->comment('Calendário anual de alíquotas IBS/CBS da reforma tributária');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->unsignedTinyInteger('crt')->nullable()->after('document')
                ->comment('Código de Regime Tributário (CRT). Enum: 1=Simples; 2=Simples excesso; 3=Normal');
            $table->string('tax_regime', 30)->nullable()->after('crt')
                ->comment(ColumnCommentBuilder::forEnum('Regime tributário da filial', TaxRegime::class));
            $table->string('state_registration', 30)->nullable()->after('tax_regime')
                ->comment('Inscrição estadual (IE) da filial emissora');
            $table->string('municipal_registration', 30)->nullable()->after('state_registration')
                ->comment('Inscrição municipal (IM) da filial emissora');
            $table->string('cnae', 10)->nullable()->after('municipal_registration')
                ->comment('CNAE principal da filial. Formato: 7 dígitos');
            $table->string('ibge_code', 7)->nullable()->after('cnae')
                ->comment('Código IBGE do município sede. Formato: 7 dígitos');
            $table->string('fiscal_environment', 20)->default('homologation')->after('ibge_code')
                ->comment('Ambiente de emissão fiscal. Enum: production=Produção; homologation=Homologação');
            $table->string('rental_iss_policy', 30)->default('nao_incidencia')->after('fiscal_environment')
                ->comment('Política ISS em locações. Enum: nao_incidencia=Não incidência; incidencia=Incidência');
            $table->boolean('simples_hybrid')->default(false)->after('rental_iss_policy')
                ->comment('Optante pelo Simples Nacional em regime híbrido (Anexo III/IV + Fator R)');
            $table->decimal('simples_factor_r', 8, 4)->nullable()->after('simples_hybrid')
                ->comment('Fator R do Simples Nacional quando aplicável');
            $table->string('csc', 50)->nullable()->after('simples_factor_r')
                ->comment('Código de Segurança do Contribuinte (CSC) para NFC-e');
            $table->string('csc_id', 10)->nullable()->after('csc')
                ->comment('Identificador do CSC fornecido pela SEFAZ');
            $table->text('certificate_path')->nullable()->after('csc_id')
                ->comment('Caminho do certificado digital A1 da filial');
            $table->string('certificate_password')->nullable()->after('certificate_path')
                ->comment('Senha do certificado digital (armazenada criptografada)');
            $table->date('certificate_valid_until')->nullable()->after('certificate_password')
                ->comment('Data de validade do certificado digital');
            $table->json('inf_resp_tec')->nullable()->after('certificate_valid_until')
                ->comment('Dados do responsável técnico (infRespTec) em JSON');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->unsignedTinyInteger('ind_ie_dest')->nullable()->after('icms_taxpayer_type')
                ->comment('Indicador IE do destinatário (NFe). Enum: 1=Contribuinte ICMS; 2=Contribuinte isento; 9=Não contribuinte');
            $table->boolean('ind_final')->default(false)->after('ind_ie_dest')
                ->comment('Consumidor final na operação (indFinal NFe)');
            $table->boolean('is_simples_nacional')->default(false)->after('ind_final')
                ->comment('Optante pelo Simples Nacional');
            $table->boolean('is_ibscbs_taxpayer')->default(false)->after('is_simples_nacional')
                ->comment('Sujeito à tributação IBS/CBS na reforma tributária');
            $table->string('suframa', 20)->nullable()->after('is_ibscbs_taxpayer')
                ->comment('Inscrição SUFRAMA para Zona Franca de Manaus');
            $table->string('legal_nature_code', 10)->nullable()->after('suframa')
                ->comment('Código da natureza jurídica (Receita Federal). FK lógica: fiscal_legal_natures.code');
            $table->string('legal_nature_label')->nullable()->after('legal_nature_code')
                ->comment('Descrição da natureza jurídica para exibição');
            $table->string('public_sphere', 20)->default('nenhum')->after('legal_nature_label')
                ->comment('Esfera pública legada (substituída por tp_ente_gov)');
            $table->unsignedTinyInteger('tp_ente_gov')->nullable()->after('public_sphere')
                ->comment('Tipo de ente governamental (NFe setor público). Enum: 1=União; 2=Estado; 3=DF; 4=Município');
            $table->boolean('is_public_law')->default(false)->after('tp_ente_gov')
                ->comment('Entidade de direito público');
            $table->boolean('is_public_company')->default(false)->after('is_public_law')
                ->comment('Empresa pública ou economia mista');
            $table->string('nif', 30)->nullable()->after('is_public_company')
                ->comment('NIF — número de identificação fiscal no exterior');
            $table->string('c_nao_nif', 5)->nullable()->after('nif')
                ->comment('Motivo de ausência de NIF para estrangeiros (NFe)');
        });

        Schema::table('partner_addresses', function (Blueprint $table) {
            $table->string('ibge_code', 7)->nullable()->after('state')
                ->comment('Código IBGE do município. Formato: 7 dígitos');
        });

        Schema::table('tax_group_ibs_cbs_rules', function (Blueprint $table) {
            $table->string('cst_code', 3)->nullable()->after('tax_group_id')
                ->comment('CST IBS/CBS. FK lógica: fiscal_cst_ibs_cbs.code');
            $table->string('class_trib_code', 6)->nullable()->after('tax_classification')
                ->comment('Classificação tributária. FK lógica: fiscal_class_trib.code');
            $table->string('cst_reg', 3)->nullable()->after('class_trib_code')
                ->comment('CST de regularização IBS/CBS');
            $table->string('class_trib_reg', 6)->nullable()->after('cst_reg')
                ->comment('Classificação tributária de regularização');
        });

        Schema::table('service_activities', function (Blueprint $table) {
            $table->string('iss_exigibility', 5)->default('1')->after('iss_rate')
                ->comment('Exigibilidade ISS (NFSe). Enum: 1=Exigível; 2=Não incidência; 3=Isenção; 4=Exportação; 5=Imunidade; 6=Suspensa judicial; 7=Suspensa administrativa');
            $table->string('incidence_ibge', 7)->nullable()->after('iss_exigibility')
                ->comment('Município de incidência ISS (código IBGE). Formato: 7 dígitos');
        });
    }

    public function down(): void
    {
        Schema::table('service_activities', function (Blueprint $table) {
            $table->dropColumn(['iss_exigibility', 'incidence_ibge']);
        });

        Schema::table('tax_group_ibs_cbs_rules', function (Blueprint $table) {
            $table->dropColumn(['cst_code', 'class_trib_code', 'cst_reg', 'class_trib_reg']);
        });

        Schema::table('partner_addresses', function (Blueprint $table) {
            $table->dropColumn('ibge_code');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['ind_ie_dest', 'ind_final', 'is_simples_nacional', 'is_ibscbs_taxpayer', 'suframa', 'legal_nature_code', 'legal_nature_label', 'public_sphere', 'tp_ente_gov', 'is_public_law', 'is_public_company', 'nif', 'c_nao_nif']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['crt', 'tax_regime', 'state_registration', 'municipal_registration', 'cnae', 'ibge_code', 'fiscal_environment', 'rental_iss_policy', 'simples_hybrid', 'simples_factor_r', 'csc', 'csc_id', 'certificate_path', 'certificate_password', 'certificate_valid_until', 'inf_resp_tec']);
        });

        Schema::dropIfExists('fiscal_rate_calendar');
        Schema::dropIfExists('fiscal_legal_natures');
        Schema::dropIfExists('fiscal_in1234_withholding_lines');
        Schema::dropIfExists('fiscal_ctrib_nac');
        Schema::dropIfExists('fiscal_class_trib');
        Schema::dropIfExists('fiscal_cst_ibs_cbs');
        Schema::dropIfExists('fiscal_lc116_services');
        Schema::dropIfExists('fiscal_municipalities');
        Schema::dropIfExists('fiscal_cfops');
    }
};
