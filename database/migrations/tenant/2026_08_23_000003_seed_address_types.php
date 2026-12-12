<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('address_types')) {
            return;
        }

        $now = now();

        foreach (config('gestaohub.default_address_types', []) as $name) {
            DB::table('address_types')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('partner_addresses')) {
            DB::table('partner_addresses')
                ->where('type', 'main')
                ->update(['type' => 'Principal']);
        }
    }

    public function down(): void
    {
        // Seeds intencionais — não remove tipos já usados em endereços.
    }
};
