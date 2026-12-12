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
        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->string('agency_digit', 2)->nullable()->after('agency')
                ->comment('Dígito verificador da agência bancária');
            $table->string('account_digit', 2)->nullable()->after('account_number')
                ->comment('Dígito verificador da conta bancária');
            $table->string('wallet', 10)->nullable()->after('account_digit')
                ->comment('Carteira de cobrança CNAB');
            $table->string('wallet_variation', 10)->nullable()->after('wallet')
                ->comment('Variação da carteira (ex.: BB)');
            $table->string('convenio', 20)->nullable()->after('wallet_variation')
                ->comment('Número do convênio de cobrança');
            $table->string('beneficiary_code', 20)->nullable()->after('convenio')
                ->comment('Código do beneficiário/cedente no banco');
            $table->string('client_code', 20)->nullable()->after('beneficiary_code')
                ->comment('Código do cliente no banco');
            $table->string('transmission_code', 20)->nullable()->after('client_code')
                ->comment('Código de transmissão (cooperativas)');
            $table->string('posto', 10)->nullable()->after('transmission_code')
                ->comment('Posto da cooperativa (Sicredi)');
            $table->string('ios', 5)->nullable()->after('posto')
                ->comment('IOS Santander');
            $table->string('cnab_layout', 10)->nullable()->after('ios')
                ->comment('Layout CNAB preferido. Enum: 240; 400');
            $table->unsignedBigInteger('next_our_number')->default(1)->after('cnab_layout')
                ->comment('Próximo sequencial de nosso número');
            $table->unsignedBigInteger('next_remittance_number')->default(1)->after('next_our_number')
                ->comment('Próximo sequencial de arquivo remessa');
            $table->json('default_instructions')->nullable()->after('next_remittance_number')
                ->comment('Instruções CNAB padrão (juros, multa, protesto)');
            $table->boolean('cnab_enabled')->default(false)->after('default_instructions')
                ->comment(SchemaComments::activeFlag('cobrança CNAB nesta conta'));
        });

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->unsignedSmallInteger('protest_days')->nullable()->after('generates_bank_slip')
                ->comment('Dias para protesto padrão em boletos');
            $table->unsignedSmallInteger('negativation_days')->nullable()->after('protest_days')
                ->comment('Dias para negativação padrão em boletos');
            $table->unsignedSmallInteger('write_off_days')->nullable()->after('negativation_days')
                ->comment('Dias para baixa automática padrão');
        });

        Schema::create('bank_slips', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()
                ->comment('Identificador público do boleto. Formato: UUID v4');
            $table->foreignUuid('financial_title_id')
                ->comment(ColumnCommentBuilder::make('Título financeiro vinculado')
                    ->fk('financial_titles')
                    ->build())
                ->constrained('financial_titles')->restrictOnDelete();
            $table->foreignUuid('financial_account_id')
                ->comment(ColumnCommentBuilder::make('Conta bancária emissora')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignUuid('payment_method_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Forma de pagamento')
                    ->fk('payment_methods')
                    ->build())
                ->constrained('payment_methods')->nullOnDelete();
            $table->string('our_number', 30)->comment('Nosso número no banco');
            $table->string('document_number', 30)->nullable()->comment('Seu número / número do documento');
            $table->string('digitable_line', 60)->nullable()->comment('Linha digitável FEBRABAN');
            $table->string('barcode', 60)->nullable()->comment('Código de barras FEBRABAN');
            $table->string('status', 30)->default('draft')
                ->comment('Situação do boleto (draft, remitted, registered, write_off_pending, paid, etc.)');
            $table->json('instructions_snapshot')->nullable()
                ->comment('Snapshot das instruções enviadas ao banco');
            $table->boolean('is_current')->default(true)->comment('Indica o boleto vigente do título');
            $table->timestamps();

            $table->index(['financial_title_id', 'is_current']);
            $table->index(['status', 'our_number']);

            $table->comment('Boletos bancários vinculados a títulos a receber');
        });

        Schema::create('cnab_files', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('type', 20)->comment('Tipo do arquivo. Enum: remittance; return');
            $table->foreignUuid('financial_account_id')
                ->comment(ColumnCommentBuilder::make('Conta bancária')
                    ->fk('financial_accounts')
                    ->build())
                ->constrained('financial_accounts')->restrictOnDelete();
            $table->string('bank_code', 10)->comment('Código COMPE do banco');
            $table->string('layout', 10)->nullable()->comment('Layout CNAB (240 ou 400)');
            $table->unsignedInteger('sequence')->default(1)->comment('Sequencial do arquivo');
            $table->string('original_name')->comment('Nome original do arquivo');
            $table->string('storage_path')->comment('Caminho no storage tenant');
            $table->string('file_hash', 64)->nullable()->comment('Hash SHA-256 para idempotência');
            $table->string('status', 20)->default('generated')
                ->comment('Situação do processamento do arquivo');
            $table->unsignedInteger('items_count')->default(0)->comment('Quantidade de títulos no arquivo');
            $table->decimal('total_amount', 15, 2)->default(0)->comment('Valor total dos títulos');
            $table->json('meta')->nullable()->comment('Metadados do arquivo (movimento, etc.)');
            $table->uuid('created_by')->nullable()
                ->comment('Usuário que gerou/importou. FK lógica: users.id');
            $table->timestamps();

            $table->index(['type', 'status']);

            $table->comment('Arquivos CNAB de remessa e retorno');
        });

        Schema::create('cnab_file_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('cnab_file_id')
                ->comment(ColumnCommentBuilder::make('Arquivo CNAB')
                    ->fk('cnab_files')
                    ->build())
                ->constrained('cnab_files')->cascadeOnDelete();
            $table->foreignUuid('bank_slip_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Boleto vinculado')
                    ->fk('bank_slips')
                    ->build())
                ->constrained('bank_slips')->nullOnDelete();
            $table->foreignUuid('financial_title_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Título financeiro')
                    ->fk('financial_titles')
                    ->build())
                ->constrained('financial_titles')->nullOnDelete();
            $table->string('our_number', 30)->nullable()->comment('Nosso número na linha');
            $table->string('movement', 10)->nullable()->comment('Código de movimento remessa');
            $table->string('occurrence_code', 10)->nullable()->comment('Código de ocorrência retorno');
            $table->timestamps();

            $table->comment('Itens/lines de arquivos CNAB');
        });

        Schema::create('cnab_occurrences', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('financial_title_id')
                ->comment(ColumnCommentBuilder::make('Título financeiro')
                    ->fk('financial_titles')
                    ->build())
                ->constrained('financial_titles')->restrictOnDelete();
            $table->foreignUuid('bank_slip_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Boleto')
                    ->fk('bank_slips')
                    ->build())
                ->constrained('bank_slips')->nullOnDelete();
            $table->foreignUuid('cnab_file_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Arquivo CNAB origem')
                    ->fk('cnab_files')
                    ->build())
                ->constrained('cnab_files')->nullOnDelete();
            $table->string('direction', 20)->comment('Direção. Enum: remittance; return');
            $table->string('event', 40)->comment('Evento canônico (registered, paid, written_off, etc.)');
            $table->string('bank_code', 10)->nullable()->comment('Código bruto do banco');
            $table->json('reasons')->nullable()->comment('Motivos de rejeição/ocorrência');
            $table->decimal('paid_amount', 15, 2)->nullable()->comment('Valor pago no retorno');
            $table->decimal('interest_amount', 15, 2)->nullable()->comment('Juros no retorno');
            $table->decimal('fine_amount', 15, 2)->nullable()->comment('Multa no retorno');
            $table->decimal('discount_amount', 15, 2)->nullable()->comment('Desconto no retorno');
            $table->timestamp('processed_at')->nullable()->comment('Data/hora do processamento');
            $table->timestamps();

            $table->index(['financial_title_id', 'event']);

            $table->comment('Histórico CNAB por título (remessa/retorno)');
        });

        Schema::table('financial_settlements', function (Blueprint $table) {
            $table->foreignUuid('cnab_occurrence_id')->nullable()->after('notes')
                ->comment(ColumnCommentBuilder::make('Ocorrência CNAB que originou a baixa')
                    ->fk('cnab_occurrences')
                    ->build())
                ->constrained('cnab_occurrences')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('financial_settlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cnab_occurrence_id');
        });

        Schema::dropIfExists('cnab_occurrences');
        Schema::dropIfExists('cnab_file_items');
        Schema::dropIfExists('cnab_files');
        Schema::dropIfExists('bank_slips');

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropColumn(['protest_days', 'negativation_days', 'write_off_days']);
        });

        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->dropColumn([
                'agency_digit',
                'account_digit',
                'wallet',
                'wallet_variation',
                'convenio',
                'beneficiary_code',
                'client_code',
                'transmission_code',
                'posto',
                'ios',
                'cnab_layout',
                'next_our_number',
                'next_remittance_number',
                'default_instructions',
                'cnab_enabled',
            ]);
        });
    }
};
