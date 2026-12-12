<?php

use App\Enums\PartnerType;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('partners', 'uuid')) {
            return;
        }

        Schema::table('partners', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id')
                ->comment('Identificador público estável do parceiro. Formato: UUID v4');
            $table->string('type', 20)->default('pj')->after('uuid')
                ->comment(ColumnCommentBuilder::forEnum('Tipo de pessoa do parceiro', PartnerType::class));
            $table->string('legal_name')->nullable()->after('name')
                ->comment('Razão social (PJ) ou nome civil completo (PF)');
            $table->string('trade_name')->nullable()->after('legal_name')
                ->comment('Nome fantasia ou apelido comercial');
            $table->string('document', 20)->nullable()->after('trade_name')
                ->comment('CPF ou CNPJ sem máscara. Formato: apenas dígitos');
            $table->string('foreign_document', 50)->nullable()->after('document')
                ->comment('Documento fiscal de estrangeiro quando type=foreign');
            $table->string('phone', 20)->nullable()->after('email')
                ->comment('Telefone principal. Formato: apenas dígitos com DDD');
            $table->string('whatsapp', 20)->nullable()->after('phone')
                ->comment('WhatsApp principal. Formato: apenas dígitos com DDD');
            $table->decimal('credit_limit', 15, 2)->nullable()->after('whatsapp')
                ->comment('Limite de crédito comercial concedido ao parceiro');
            $table->boolean('is_lead')->default(false)->after('status')
                ->comment('Indica prospecto em qualificação (ainda não convertido em cliente)');
            $table->boolean('is_client')->default(false)->after('is_lead')
                ->comment('Indica cliente ativo que pode contratar locação ou compra');
            $table->boolean('is_supplier')->default(false)->after('is_client')
                ->comment('Indica fornecedor de produtos ou serviços');
            $table->boolean('is_carrier')->default(false)->after('is_supplier')
                ->comment('Indica transportadora responsável por entregas/retiradas');
            $table->boolean('is_representative')->default(false)->after('is_carrier')
                ->comment('Indica representante comercial ou corretor');
            $table->boolean('is_employee')->default(false)->after('is_representative')
                ->comment('Indica colaborador interno vinculado como parceiro');
            $table->uuid('commercial_responsible_id')->nullable()->after('is_employee')
                ->comment(ColumnCommentBuilder::make('Usuário responsável comercial pelo parceiro')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->string('origin')->nullable()->after('commercial_responsible_id')
                ->comment('Canal de origem legado (texto livre — migrado para partner_origin_id)');
            $table->string('classification')->nullable()->after('origin')
                ->comment('Classificação comercial legada (texto livre — migrado para partner_classification_id)');
            $table->foreignUuid('merged_into_id')->nullable()->after('classification')
                ->comment(ColumnCommentBuilder::make('Parceiro destino quando este cadastro foi mesclado')
                    ->fk('partners')
                    ->build())
                ->constrained('partners')->nullOnDelete();
            $table->json('custom_fields')->nullable()->after('merged_into_id')
                ->comment('Campos personalizados (EAV) serializados em JSON');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropForeign(['merged_into_id']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'uuid', 'type', 'legal_name', 'trade_name', 'document', 'foreign_document',
                'phone', 'whatsapp', 'credit_limit', 'is_lead', 'is_client', 'is_supplier',
                'is_carrier', 'is_representative', 'is_employee',
                'commercial_responsible_id', 'origin', 'classification', 'merged_into_id', 'custom_fields',
            ]);
        });
    }
};
