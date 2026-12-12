<?php

use App\Enums\PriceTablePurpose;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_tables', function (Blueprint $table) {
            $table->string('purpose', 20)
                ->default(PriceTablePurpose::Sale->value)
                ->after('name')
                ->comment(ColumnCommentBuilder::forEnum(
                    'Finalidade da tabela de preços: venda ou locação',
                    PriceTablePurpose::class,
                ));
            $table->boolean('is_default')
                ->default(false)
                ->after('active')
                ->comment('Indica tabela padrão do tenant para a finalidade (purpose). Apenas uma por purpose');
            $table->json('period_brackets')
                ->nullable()
                ->after('valid_until')
                ->comment('Faixas de dias para locação (ex.: [7,15,30]). Formato: JSON array de inteiros ordenados. Só locação');
        });

        Schema::create('price_table_item_periods', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('price_table_item_id')
                ->comment(ColumnCommentBuilder::make('Item da tabela de preços')
                    ->fk('price_table_items')
                    ->build())
                ->constrained('price_table_items')
                ->cascadeOnDelete();
            $table->unsignedInteger('up_to_days')
                ->comment('Até quantos dias de locação (inclusivo) vale este preço');
            $table->decimal('unit_price', 15, 2)
                ->comment('Preço da faixa de locação. Formato: decimal com 2 casas');
            $table->timestamps();

            $table->unique(['price_table_item_id', 'up_to_days'], 'price_table_item_period_unique');
            $table->comment('Preços por faixa de dias em item de tabela de locação');
        });

        DB::table('price_tables')->update(['purpose' => PriceTablePurpose::Sale->value]);

        $defaultTable = DB::table('price_tables')
            ->where('name', 'Tabela Padrão 2026')
            ->whereNull('deleted_at')
            ->first();

        if (! $defaultTable) {
            $defaultTable = DB::table('price_tables')
                ->where('active', true)
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->first();
        }

        if ($defaultTable) {
            DB::table('price_tables')
                ->where('id', $defaultTable->id)
                ->update(['is_default' => true]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_table_item_periods');

        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'is_default', 'period_brackets']);
        });
    }
};
