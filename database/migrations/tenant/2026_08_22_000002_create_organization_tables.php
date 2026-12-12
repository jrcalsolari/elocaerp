<?php

use App\Enums\RentalBillingMode;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável da filial. Formato: UUID v4');
            $table->string('name')->comment('Nome ou razão social da filial');
            $table->string('trade_name')->nullable()->comment('Nome fantasia da filial');
            $table->string('document', 20)->nullable()
                ->comment('CNPJ da filial sem máscara. Formato: 14 dígitos');
            $table->string('email')->nullable()->comment('E-mail principal de contato da filial');
            $table->string('phone', 20)->nullable()
                ->comment('Telefone principal da filial. Formato: apenas dígitos com DDD');
            $table->boolean('is_main')->default(false)
                ->comment('Indica filial matriz do tenant. Apenas uma filial principal por tenant');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('filial'));
            $table->json('address')->nullable()
                ->comment('Endereço estruturado da filial (logradouro, número, CEP, cidade, UF)');
            $table->string('rental_billing_mode', 30)->default('invoice_and_nfse')
                ->comment(ColumnCommentBuilder::forEnum('Modo de faturamento de locação da filial', RentalBillingMode::class));
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Filial ou unidade operacional do tenant');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público estável do depósito. Formato: UUID v4');
            $table->foreignUuid('branch_id')
                ->comment(ColumnCommentBuilder::make('Filial proprietária do depósito')
                    ->fk('branches')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('name')->comment('Nome do depósito ou almoxarifado');
            $table->string('code', 20)->nullable()
                ->comment('Código interno do depósito para identificação rápida');
            $table->boolean('active')->default(true)
                ->comment(SchemaComments::activeFlag('depósito'));
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Depósito ou almoxarifado vinculado a uma filial');
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('key')->unique()->comment('Chave de configuração do tenant (identificador único)');
            $table->json('value')->nullable()->comment('Valor da configuração em JSON');
            $table->timestamps();

            $table->comment('Configurações chave-valor do tenant');
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial da sequência numérica')
                    ->fk('branches')
                    ->extra('Nulo quando a sequência é global ao tenant')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->string('document_type', 50)
                ->comment('Tipo de documento cuja numeração é controlada. Valores conforme chaves de CommercialDocumentType ou FiscalDocumentType');
            $table->string('prefix', 20)->nullable()
                ->comment('Prefixo opcional concatenado ao número gerado');
            $table->unsignedBigInteger('next_number')->default(1)
                ->comment('Próximo número sequencial a ser atribuído');
            $table->timestamps();

            $table->unique(['branch_id', 'document_type']);
            $table->comment('Controle de numeração sequencial de documentos por filial e tipo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('branches');
    }
};
