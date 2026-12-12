<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('address_types') && ! Schema::hasColumn('address_types', 'is_primary')) {
            Schema::table('address_types', function (Blueprint $table) {
                $table->boolean('is_primary')->default(false)->after('active')
                    ->comment('Marca o tipo padrão de endereço principal (ex.: Principal) no catálogo');
            });
        }

        if (Schema::hasTable('address_types') && Schema::hasColumn('address_types', 'is_primary')) {
            $hasPrimary = DB::table('address_types')->where('is_primary', true)->exists();

            if (! $hasPrimary) {
                $primaryId = DB::table('address_types')->where('name', 'Principal')->value('id')
                    ?? DB::table('address_types')->orderBy('id')->value('id');

                if ($primaryId) {
                    DB::table('address_types')->where('id', $primaryId)->update(['is_primary' => true]);
                }
            }
        }

        if (! Schema::hasTable('partner_addresses') || ! Schema::hasColumn('partner_addresses', 'is_primary')) {
            return;
        }

        DB::table('partner_addresses')
            ->whereIn('type', ['main', 'Principal'])
            ->update(['is_primary' => true]);

        $partnerIds = DB::table('partner_addresses')
            ->select('partner_id')
            ->groupBy('partner_id')
            ->pluck('partner_id');

        foreach ($partnerIds as $partnerId) {
            $hasPrimary = DB::table('partner_addresses')
                ->where('partner_id', $partnerId)
                ->where('is_primary', true)
                ->exists();

            if ($hasPrimary) {
                continue;
            }

            $firstId = DB::table('partner_addresses')
                ->where('partner_id', $partnerId)
                ->orderBy('id')
                ->value('id');

            if ($firstId) {
                DB::table('partner_addresses')->where('id', $firstId)->update(['is_primary' => true]);
            }
        }
    }

    public function down(): void
    {
        // Idempotente — não reverte dados já corrigidos.
    }
};
