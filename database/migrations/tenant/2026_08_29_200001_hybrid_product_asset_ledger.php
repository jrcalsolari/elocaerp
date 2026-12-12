<?php

use App\Enums\StockMovementTrack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 50)->unique()->comment('Identificador estável do tipo (ex.: equipment, vehicle)');
            $table->string('name')->comment('Nome exibido do tipo de bem');
            $table->json('field_groups')->nullable()->comment('Grupos/campos extras nativos por tipo');
            $table->unsignedSmallInteger('sort_order')->default(0)->comment('Ordem de exibição no catálogo');
            $table->boolean('active')->default(true)->comment('Tipo ativo para novos cadastros');
            $table->timestamps();

            $table->comment('Tipos de bem para cadastro enriquecido (equipamento, veículo, etc.)');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('rental_enabled')->default(true)->after('control_mode')
                ->comment('Produto disponível para locação');
            $table->boolean('sale_enabled')->default(true)->after('rental_enabled')
                ->comment('Produto disponível para venda (estoque quantitativo ou bem da frota)');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignUuid('asset_type_id')->nullable()->after('product_id')
                ->comment('Tipo de bem (equipamento, veículo, etc.)')
                ->constrained('asset_types')->nullOnDelete();
            $table->string('manufacturer', 120)->nullable()->after('asset_tag_key')
                ->comment('Fabricante do equipamento');
            $table->string('model', 120)->nullable()->after('manufacturer')
                ->comment('Modelo do equipamento');
            $table->unsignedSmallInteger('manufactured_year')->nullable()->after('model')
                ->comment('Ano de fabricação');
            $table->date('purchased_at')->nullable()->after('manufactured_year')
                ->comment('Data de compra do bem');
            $table->decimal('purchase_value', 15, 2)->nullable()->after('purchased_at')
                ->comment('Valor de aquisição');
            $table->foreignUuid('supplier_id')->nullable()->after('purchase_value')
                ->comment('Fornecedor da compra')
                ->constrained('partners')->nullOnDelete();
            $table->string('entry_invoice', 60)->nullable()->after('supplier_id')
                ->comment('Nota fiscal de entrada');
            $table->date('in_service_at')->nullable()->after('entry_invoice')
                ->comment('Data de entrada em operação');
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('in_service_at')
                ->comment('Garantia em meses');
            $table->date('warranty_until')->nullable()->after('warranty_months')
                ->comment('Data final da garantia');
            $table->decimal('indemnity_value', 15, 2)->nullable()->after('warranty_until')
                ->comment('Valor de indenização em caso de perda');
            $table->string('condition', 20)->nullable()->after('indemnity_value')
                ->comment('Estado de conservação: excellent, good, fair, poor');
            $table->string('location_notes', 255)->nullable()->after('branch_id')
                ->comment('Local físico do bem (pátio, prateleira, etc.)');
            $table->uuid('responsible_user_id')->nullable()->after('location_notes')
                ->comment('Usuário responsável. FK lógica: users.id');
            $table->text('notes')->nullable()->after('responsible_user_id')
                ->comment('Observações gerais do equipamento');
            $table->timestamp('sold_at')->nullable()->after('notes')
                ->comment('Data e hora da venda do bem');
            $table->json('type_attributes')->nullable()->after('custom_fields')
                ->comment('Campos nativos específicos do tipo de bem');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('track', 20)->default(StockMovementTrack::Sale->value)->after('type')
                ->comment('Pool de estoque: sale (venda) ou rental (frota/locação)');
            $table->foreignUuid('asset_id')->nullable()->after('product_id')
                ->comment('Bem serializado movimentado')
                ->constrained('assets')->nullOnDelete();
            $table->foreignUuid('branch_id')->nullable()->after('warehouse_id')
                ->comment('Filial de origem da movimentação')
                ->constrained('branches')->nullOnDelete();
            $table->foreignUuid('destination_branch_id')->nullable()->after('destination_warehouse_id')
                ->comment('Filial de destino (transferências entre filiais)')
                ->constrained('branches')->nullOnDelete();

            $table->index(['track', 'created_at']);
            $table->index(['asset_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['track', 'created_at']);
            $table->dropIndex(['asset_id', 'created_at']);
            $table->dropConstrainedForeignId('destination_branch_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('asset_id');
            $table->dropColumn('track');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('asset_type_id');
            $table->dropColumn([
                'manufacturer', 'model', 'manufactured_year', 'purchased_at', 'purchase_value',
                'entry_invoice', 'in_service_at', 'warranty_months', 'warranty_until',
                'indemnity_value', 'condition', 'location_notes', 'responsible_user_id',
                'notes', 'sold_at', 'type_attributes',
            ]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['rental_enabled', 'sale_enabled']);
        });

        Schema::dropIfExists('asset_types');
    }
};
