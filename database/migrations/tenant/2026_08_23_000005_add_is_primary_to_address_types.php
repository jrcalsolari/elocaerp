<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('address_types')) {
            return;
        }

        Schema::table('address_types', function (Blueprint $table) {
            if (! Schema::hasColumn('address_types', 'is_primary')) {
                $table->boolean('is_primary')->default(false)->after('active')
                    ->comment('Marca o tipo padrão de endereço principal (ex.: Principal) no catálogo');
            }
        });

        DB::table('address_types')->update(['is_primary' => false]);

        $primaryId = DB::table('address_types')->where('name', 'Principal')->value('id')
            ?? DB::table('address_types')->orderBy('id')->value('id');

        if ($primaryId) {
            DB::table('address_types')->where('id', $primaryId)->update(['is_primary' => true]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('address_types')) {
            return;
        }

        Schema::table('address_types', function (Blueprint $table) {
            if (Schema::hasColumn('address_types', 'is_primary')) {
                $table->dropColumn('is_primary');
            }
        });
    }
};
