<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_units')) {
            return;
        }

        $now = now();

        foreach ([
            ['code' => 'UN', 'name' => 'Unidade'],
            ['code' => 'PC', 'name' => 'Peça'],
            ['code' => 'CX', 'name' => 'Caixa'],
            ['code' => 'PCT', 'name' => 'Pacote'],
            ['code' => 'KG', 'name' => 'Quilograma'],
            ['code' => 'G', 'name' => 'Grama'],
            ['code' => 'L', 'name' => 'Litro'],
            ['code' => 'ML', 'name' => 'Mililitro'],
            ['code' => 'M', 'name' => 'Metro'],
            ['code' => 'M2', 'name' => 'Metro quadrado'],
            ['code' => 'M3', 'name' => 'Metro cúbico'],
            ['code' => 'PAR', 'name' => 'Par'],
            ['code' => 'DZ', 'name' => 'Dúzia'],
            ['code' => 'HR', 'name' => 'Hora'],
            ['code' => 'SV', 'name' => 'Serviço'],
        ] as $unit) {
            DB::table('product_units')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'code' => $unit['code'],
                'name' => $unit['name'],
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Seeds intencionais — não remove unidades já usadas em produtos.
    }
};
