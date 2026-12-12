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
        Schema::create('partner_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('partner_id')
                ->comment(SchemaComments::partnerId())
                ->constrained()->cascadeOnDelete();
            $table->string('name')->comment('Nome da pessoa de contato');
            $table->string('role')->nullable()
                ->comment('Função ou cargo do contato (ex.: Comercial, Financeiro). FK lógica: contact_types.name');
            $table->string('email')->nullable()->comment('E-mail do contato');
            $table->string('phone', 20)->nullable()
                ->comment('Telefone do contato. Formato: apenas dígitos com DDD');
            $table->string('whatsapp', 20)->nullable()
                ->comment('WhatsApp do contato. Formato: apenas dígitos com DDD');
            $table->boolean('is_primary')->default(false)
                ->comment('Indica contato principal do parceiro. Apenas um true por parceiro');
            $table->timestamps();

            $table->comment('Pessoas de contato vinculadas ao parceiro');
        });

        Schema::create('partner_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('partner_id')
                ->comment(SchemaComments::partnerId())
                ->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('main')
                ->comment(ColumnCommentBuilder::make('Finalidade do endereço')
                    ->logicalFk('address_types', 'name')
                    ->extra('Valores típicos: Principal, Cobrança, Entrega, Correspondência')
                    ->build());
            $table->string('zip_code', 10)->nullable()
                ->comment('CEP do endereço. Formato: 8 dígitos sem máscara');
            $table->string('street')->nullable()->comment('Logradouro (rua, avenida, etc.)');
            $table->string('number', 20)->nullable()->comment('Número do imóvel ou S/N');
            $table->string('complement')->nullable()->comment('Complemento (sala, bloco, andar)');
            $table->string('neighborhood')->nullable()->comment('Bairro');
            $table->string('city')->nullable()->comment('Município');
            $table->string('state', 2)->nullable()->comment('UF. Formato: sigla com 2 letras');
            $table->string('country', 2)->default('BR')
                ->comment('País. Formato: código ISO 3166-1 alpha-2');
            $table->boolean('is_primary')->default(false)
                ->comment('Indica endereço principal/sede. Apenas um true por parceiro. Geralmente coincide com type=Principal');
            $table->timestamps();

            $table->comment('Endereços do parceiro por finalidade');
        });

        Schema::create('partner_roles', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('partner_id')
                ->comment(SchemaComments::partnerId())
                ->constrained()->cascadeOnDelete();
            $table->string('role_key')->comment('Papel operacional atribuído (chave interna do sistema)');
            $table->timestamp('assigned_at')->useCurrent()
                ->comment('Data e hora em que o papel foi atribuído');
            $table->timestamps();

            $table->unique(['partner_id', 'role_key']);
            $table->comment('Histórico de papéis operacionais do parceiro');
        });

        Schema::create('partner_bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('partner_id')
                ->comment(SchemaComments::partnerId())
                ->constrained()->cascadeOnDelete();
            $table->string('bank_code', 10)->nullable()
                ->comment('Código COMPE do banco. Formato: 3 dígitos');
            $table->string('bank_name')->nullable()->comment('Nome do banco');
            $table->string('agency', 20)->nullable()->comment('Agência bancária');
            $table->string('account_number', 30)->nullable()->comment('Número da conta com dígito');
            $table->string('account_type', 20)->nullable()
                ->comment('Tipo de conta (corrente, poupança, pagamento)');
            $table->string('pix_key')->nullable()->comment('Chave PIX preferencial para recebimentos');
            $table->boolean('is_primary')->default(false)
                ->comment('Indica conta bancária principal do parceiro');
            $table->timestamps();

            $table->comment('Contas bancárias e PIX do parceiro');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_bank_accounts');
        Schema::dropIfExists('partner_roles');
        Schema::dropIfExists('partner_addresses');
        Schema::dropIfExists('partner_contacts');
    }
};
