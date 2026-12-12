<?php

use App\Enums\AssetStatus;
use App\Enums\ControlMode;
use App\Enums\StockMovementType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('parent_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Categoria pai na hierarquia')
                    ->fk('product_categories')
                    ->build())
                ->constrained('product_categories')->nullOnDelete();
            $table->string('name')->comment('Nome da categoria de produtos');
            $table->string('slug')->nullable()->comment('Identificador legível para URLs e integrações');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('categoria'));
            $table->timestamps();

            $table->comment('Hierarquia de categorias do catálogo de produtos');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()->comment('Identificador público estável do produto. Formato: UUID v4');
            $table->string('sku', 50)->nullable()->comment('Código interno SKU do produto');
            $table->string('name')->comment('Nome comercial do produto');
            $table->text('description')->nullable()->comment('Descrição detalhada para catálogo e documentos');
            $table->string('control_mode', 30)->default('quantity_tracked')
                ->comment(ColumnCommentBuilder::forEnum('Modo de controle de estoque e rastreabilidade', ControlMode::class));
            $table->foreignUuid('category_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Categoria do produto no catálogo')
                    ->fk('product_categories')
                    ->build())
                ->constrained('product_categories')->nullOnDelete();
            $table->foreignUuid('default_tax_group_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Grupo tributário padrão aplicado ao produto')
                    ->logicalFk('tax_groups', 'id')
                    ->build());
            $table->foreignUuid('service_activity_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Atividade de serviço vinculada quando is_service=true')
                    ->logicalFk('service_activities', 'id')
                    ->build());
            $table->string('status')->default('active')->comment('Situação do cadastro no tenant (ex.: active, inactive)');
            $table->string('unit', 10)->default('UN')->comment('Unidade de medida padrão de estoque (ex.: UN, PC)');
            $table->decimal('sale_price', 15, 2)->nullable()->comment('Preço de venda sugerido');
            $table->decimal('cost_price', 15, 2)->nullable()->comment('Preço de custo de referência');
            $table->boolean('is_service')->default(false)->comment('Indica produto de prestação de serviço (sem estoque físico)');
            $table->json('custom_fields')->nullable()->comment('Campos personalizados (EAV) serializados em JSON');
            $table->timestamps();
            $table->softDeletes();

            $table->comment('Catálogo de produtos, serviços e itens locáveis do tenant');
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()->comment('Identificador público estável do ativo. Formato: UUID v4');
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto base do ativo seriado')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('serial_number')->nullable()->comment('Número de série do fabricante ou patrimônio');
            $table->string('asset_tag')->nullable()->comment('Etiqueta ou código interno de patrimônio');
            $table->string('status')->default('available')
                ->comment(ColumnCommentBuilder::forEnum('Situação operacional do ativo', AssetStatus::class));
            $table->foreignUuid('warehouse_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Depósito onde o ativo está fisicamente')
                    ->fk('warehouses')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->foreignUuid('branch_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Filial responsável pelo ativo')
                    ->fk('branches')
                    ->build())
                ->constrained()->nullOnDelete();
            $table->json('custom_fields')->nullable()->comment('Campos personalizados (EAV) serializados em JSON');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'serial_number']);
            $table->comment('Unidades físicas seriadas de produtos controlados individualmente');
        });

        Schema::create('asset_meters', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('asset_id')
                ->comment(ColumnCommentBuilder::make('Ativo medido')
                    ->fk('assets')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->string('meter_type', 30)->comment('Tipo de medidor (ex.: horimetro, odometro, contador)');
            $table->decimal('value', 15, 2)->comment('Valor lido no medidor na data de leitura');
            $table->timestamp('read_at')->comment('Data e hora da leitura do medidor');
            $table->timestamps();

            $table->comment('Histórico de leituras de medidores vinculados a ativos');
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto controlado por quantidade')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')
                ->comment(ColumnCommentBuilder::make('Depósito do saldo')
                    ->fk('warehouses')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 4)->default(0)->comment('Quantidade disponível em estoque');
            $table->decimal('reserved_quantity', 15, 4)->default(0)->comment('Quantidade reservada em compromissos pendentes');
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id']);
            $table->comment('Saldo de estoque por produto e depósito');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->uuid('uuid')->unique()->comment('Identificador público da movimentação. Formato: UUID v4');
            $table->foreignUuid('product_id')
                ->comment(ColumnCommentBuilder::make('Produto movimentado')
                    ->fk('products')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')
                ->comment(ColumnCommentBuilder::make('Depósito de origem ou destino da movimentação')
                    ->fk('warehouses')
                    ->build())
                ->constrained()->cascadeOnDelete();
            $table->foreignUuid('destination_warehouse_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Depósito destino em transferências entre armazéns')
                    ->fk('warehouses')
                    ->build())
                ->constrained('warehouses')->nullOnDelete();
            $table->string('type', 30)
                ->comment(ColumnCommentBuilder::forEnum('Tipo de movimentação de estoque', StockMovementType::class));
            $table->decimal('quantity', 15, 4)->comment('Quantidade movimentada (positiva ou negativa conforme o tipo)');
            $table->decimal('balance_after', 15, 4)->nullable()->comment('Saldo do produto no depósito após a movimentação');
            $table->string('reference_type')->nullable()->comment('Classe do documento ou registro de origem (polimórfico)');
            $table->uuid('reference_id')->nullable()->comment('Identificador do documento ou registro de origem (polimórfico)');
            $table->text('notes')->nullable()->comment('Observações sobre a movimentação');
            $table->uuid('user_id')->nullable()
                ->comment(ColumnCommentBuilder::make('Usuário que registrou a movimentação')
                    ->logicalFk('users', 'id')
                    ->build());
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
            $table->comment('Histórico de entradas, saídas, ajustes e transferências de estoque');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('asset_meters');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
