<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QA2-X-012: unidade inteira (UN, PC, CX…) não aceita quantidade fracionada nos documentos. As unidades de medida
 * contínua (peso, volume, comprimento, área, hora) aceitam decimais.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const FRACTIONAL_CODES = ['KG', 'G', 'L', 'ML', 'M', 'M2', 'M3', 'HR'];

    public function up(): void
    {
        if (! Schema::hasTable('product_units') || Schema::hasColumn('product_units', 'fractional_quantity')) {
            return;
        }

        Schema::table('product_units', function (Blueprint $table) {
            $table->boolean('fractional_quantity')
                ->default(false)
                ->after('name')
                ->comment('Aceita quantidade fracionada nos documentos (peso, volume, metro, hora); falso exige quantidade inteira');
        });

        DB::table('product_units')
            ->whereIn('code', self::FRACTIONAL_CODES)
            ->update(['fractional_quantity' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_units', 'fractional_quantity')) {
            Schema::table('product_units', function (Blueprint $table) {
                $table->dropColumn('fractional_quantity');
            });
        }
    }
};
