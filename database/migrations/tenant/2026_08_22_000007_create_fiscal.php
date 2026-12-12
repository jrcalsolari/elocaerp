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
        Schema::create('tax_groups', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do grupo tributário');
            $table->boolean('is_default')->default(false)->comment('Indica grupo padrão aplicado a novos produtos');
            $table->text('description')->nullable()->comment('Descrição das regras e uso do grupo');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('grupo tributário'));
            $table->timestamps();

            $table->comment('Grupos de parametrização fiscal reutilizáveis por produtos e naturezas');
        });

        Schema::create('service_activities', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('service_code', 20)->nullable()->comment('Código LC 116/2003 do serviço prestado');
            $table->string('taxation_code', 20)->nullable()->comment('Código de tributação municipal (ISS) do serviço');
            $table->string('nbs_code', 20)->nullable()->comment('Código NBS para serviços na reforma tributária');
            $table->string('cnae', 20)->nullable()->comment('CNAE vinculado à atividade de serviço');
            $table->string('description')->comment('Descrição da atividade de serviço');
            $table->decimal('iss_rate', 8, 4)->nullable()->comment('Alíquota ISS padrão da atividade (%)');
            $table->decimal('cofins_rate', 8, 4)->nullable()->comment('Alíquota COFINS padrão da atividade (%)');
            $table->decimal('pis_rate', 8, 4)->nullable()->comment('Alíquota PIS padrão da atividade (%)');
            $table->decimal('csll_rate', 8, 4)->nullable()->comment('Alíquota CSLL retida na fonte (%)');
            $table->decimal('ir_rate', 8, 4)->nullable()->comment('Alíquota IR retida na fonte (%)');
            $table->decimal('inss_rate', 8, 4)->nullable()->comment('Alíquota INSS retida na fonte (%)');
            $table->boolean('discount_taxes_from_total')->default(false)
                ->comment('Desconta impostos retidos do valor total da NFSe');
            $table->boolean('construction_civil')->default(false)
                ->comment('Atividade vinculada a obra de construção civil');
            $table->boolean('discount_deductions_from_total')->default(false)
                ->comment('Desconta deduções permitidas do valor total da NFSe');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('atividade de serviço'));
            $table->timestamps();

            $table->comment('Cadastro de atividades de serviço para ISS e retenções');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreign('default_tax_group_id')->references('id')->on('tax_groups')->nullOnDelete();
            $table->foreign('service_activity_id')->references('id')->on('service_activities')->nullOnDelete();
        });

        Schema::create('tax_group_icms_rules', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('tax_group_id')
                ->comment(ColumnCommentBuilder::make('Grupo tributário dono da regra')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('state_code', 2)->nullable()->comment('UF de destino da regra (null = regra padrão). Formato: sigla com 2 letras');
            $table->string('cst', 10)->nullable()->comment('CST ou CSOSN do ICMS aplicável');
            $table->string('origin', 5)->nullable()->comment('Origem da mercadoria na regra ICMS (0 a 8)');
            $table->string('bc_modality', 5)->nullable()->comment('Modalidade de base de cálculo do ICMS (modBC)');
            $table->decimal('bc_reduction_percent', 8, 4)->nullable()->comment('Percentual de redução da base de cálculo ICMS (%)');
            $table->decimal('rate_percent', 8, 4)->nullable()->comment('Alíquota ICMS próprio (%)');
            $table->decimal('fcp_rate', 8, 4)->nullable()->comment('Alíquota FCP — Fundo de Combate à Pobreza (%)');
            $table->decimal('deferral_percent', 8, 4)->nullable()->comment('Percentual de diferimento do ICMS (%)');
            $table->string('st_bc_modality', 5)->nullable()->comment('Modalidade de base de cálculo do ICMS-ST (modBCST)');
            $table->decimal('st_bc_reduction', 8, 4)->nullable()->comment('Percentual de redução da base de cálculo ICMS-ST (%)');
            $table->decimal('st_mva_percent', 8, 4)->nullable()->comment('MVA — margem de valor agregado para ICMS-ST (%)');
            $table->decimal('st_rate', 8, 4)->nullable()->comment('Alíquota ICMS de substituição tributária (%)');
            $table->decimal('fcp_st_rate', 8, 4)->nullable()->comment('Alíquota FCP sobre ICMS-ST (%)');
            $table->boolean('interstate_sharing')->default(false)
                ->comment('Habilita partilha interestadual do ICMS (DIFAL)');
            $table->boolean('discount_exempt')->default(false)
                ->comment('Desconta ICMS isento ou não tributado do total');
            $table->string('rule_scope', 20)->default('default')
                ->comment('Escopo da regra. Enum: default=Regra padrão; state=Regra por UF destino');
            $table->timestamps();

            $table->comment('Regras de ICMS por grupo tributário e UF');
        });

        Schema::create('tax_group_ipi_rules', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('tax_group_id')
                ->comment(ColumnCommentBuilder::make('Grupo tributário dono da regra')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('cst', 10)->nullable()->comment('CST do IPI aplicável');
            $table->string('classification_code', 20)->nullable()->comment('Código de enquadramento legal do IPI (cEnq)');
            $table->string('calculation_type', 20)->nullable()
                ->comment('Forma de cálculo do IPI. Enum: percent=Alíquota percentual; amount=Valor por unidade');
            $table->decimal('rate_percent', 8, 4)->nullable()->comment('Alíquota IPI percentual (%)');
            $table->decimal('rate_amount', 15, 4)->nullable()->comment('Valor fixo de IPI por unidade');
            $table->timestamps();

            $table->comment('Regras de IPI por grupo tributário');
        });

        Schema::create('tax_group_pis_rules', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('tax_group_id')
                ->comment(ColumnCommentBuilder::make('Grupo tributário dono da regra')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('cst', 10)->nullable()->comment('CST do PIS aplicável');
            $table->string('calculation_type', 20)->nullable()
                ->comment('Forma de cálculo do PIS. Enum: percent=Alíquota percentual; amount=Valor por unidade');
            $table->decimal('rate_percent', 8, 4)->nullable()->comment('Alíquota PIS percentual (%)');
            $table->decimal('rate_amount', 15, 4)->nullable()->comment('Valor fixo de PIS por unidade');
            $table->timestamps();

            $table->comment('Regras de PIS por grupo tributário');
        });

        Schema::create('tax_group_cofins_rules', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('tax_group_id')
                ->comment(ColumnCommentBuilder::make('Grupo tributário dono da regra')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('cst', 10)->nullable()->comment('CST do COFINS aplicável');
            $table->string('calculation_type', 20)->nullable()
                ->comment('Forma de cálculo do COFINS. Enum: percent=Alíquota percentual; amount=Valor por unidade');
            $table->decimal('rate_percent', 8, 4)->nullable()->comment('Alíquota COFINS percentual (%)');
            $table->decimal('rate_amount', 15, 4)->nullable()->comment('Valor fixo de COFINS por unidade');
            $table->timestamps();

            $table->comment('Regras de COFINS por grupo tributário');
        });

        Schema::create('tax_group_ibs_cbs_rules', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('tax_group_id')
                ->comment(ColumnCommentBuilder::make('Grupo tributário dono da regra')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('tax_classification')->nullable()->comment('Classificação tributária IBS/CBS (legado — substituído por class_trib_code)');
            $table->decimal('cbs_rate', 8, 4)->nullable()->comment('Alíquota CBS — Contribuição sobre Bens e Serviços (%)');
            $table->decimal('cbs_deferral_rate', 8, 4)->nullable()->comment('Percentual de diferimento CBS (%)');
            $table->decimal('cbs_reduction_rate', 8, 4)->nullable()->comment('Percentual de redução CBS (%)');
            $table->decimal('ibs_state_rate', 8, 4)->nullable()->comment('Alíquota IBS estadual (%)');
            $table->decimal('ibs_state_deferral', 8, 4)->nullable()->comment('Percentual de diferimento IBS estadual (%)');
            $table->decimal('ibs_state_reduction', 8, 4)->nullable()->comment('Percentual de redução IBS estadual (%)');
            $table->decimal('ibs_municipal_rate', 8, 4)->nullable()->comment('Alíquota IBS municipal (%)');
            $table->decimal('ibs_municipal_deferral', 8, 4)->nullable()->comment('Percentual de diferimento IBS municipal (%)');
            $table->decimal('ibs_municipal_reduction', 8, 4)->nullable()->comment('Percentual de redução IBS municipal (%)');
            $table->decimal('is_rate', 8, 4)->nullable()->comment('Alíquota IS — Imposto Seletivo (%)');
            $table->timestamps();

            $table->comment('Regras de IBS/CBS/IS da reforma tributária por grupo');
        });

        Schema::create('operation_natures', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da natureza de operação (ex.: Venda, Locação)');
            $table->string('pattern', 30)->default('none')
                ->comment('Padrão operacional. Enum: none=Nenhum; sale=Venda; rental=Locação; rental_return=Retorno; service=Serviço');
            $table->string('direction', 10)->default('outbound')
                ->comment('Sentido da operação. Enum: outbound=Saída; inbound=Entrada');
            $table->string('nfe_purpose', 20)->default('normal')
                ->comment('Finalidade da NF-e. Enum: normal=Normal; complement=Complementar; adjustment=Ajuste; return=Devolução');
            $table->boolean('final_consumer')->default(false)->comment('Operação com consumidor final (indFinal)');
            $table->string('service_type', 20)->default('not_applicable')
                ->comment('Tipo de prestação de serviço. Enum: not_applicable=Não aplicável; in_person=Presencial; remote=Remoto');
            $table->foreignUuid('tax_group_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Grupo tributário padrão da natureza')
                    ->fk('tax_groups')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('cfop_internal', 10)->nullable()->comment('CFOP para operações dentro do estado');
            $table->string('cfop_interstate', 10)->nullable()->comment('CFOP para operações interestaduais');
            $table->text('complementary_info')->nullable()->comment('Informações complementares padrão para NF-e/NFSe');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('natureza de operação'));
            $table->timestamps();

            $table->comment('Naturezas de operação fiscal vinculadas a CFOP e grupos tributários');
        });

        Schema::create('tax_regime_settings', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial da parametrização (null = tenant)')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('regime', 30)->default('legacy')
                ->comment(ColumnCommentBuilder::forEnum('Regime tributário vigente', TaxRegime::class));
            $table->unsignedSmallInteger('transition_year')->nullable()
                ->comment('Ano de transição entre regime legado e reforma tributária');
            $table->decimal('legacy_percent', 5, 2)->nullable()
                ->comment('Percentual de tributação no regime legado durante transição (%)');
            $table->decimal('reform_percent', 5, 2)->nullable()
                ->comment('Percentual de tributação na reforma durante transição (%)');
            $table->json('settings')->nullable()->comment('Parâmetros adicionais do regime em JSON');
            $table->timestamps();

            $table->comment('Configuração de regime tributário por filial ou tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_regime_settings');
        Schema::dropIfExists('operation_natures');
        Schema::dropIfExists('tax_group_ibs_cbs_rules');
        Schema::dropIfExists('tax_group_cofins_rules');
        Schema::dropIfExists('tax_group_pis_rules');
        Schema::dropIfExists('tax_group_ipi_rules');
        Schema::dropIfExists('tax_group_icms_rules');

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['default_tax_group_id']);
            $table->dropForeign(['service_activity_id']);
        });

        Schema::dropIfExists('service_activities');
        Schema::dropIfExists('tax_groups');
    }
};
