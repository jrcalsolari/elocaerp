<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE activation_files MODIFY state VARCHAR(20) NOT NULL COMMENT 'Estado: received, interpreted, validated, effected, skipped (auxiliar/evento) ou error'");

        DB::table('activation_files')
            ->where('state', 'error')
            ->whereNotNull('classification')
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(classification, '$.deferred')) = 'true'")
            ->update(['state' => 'skipped']);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE activation_files MODIFY state VARCHAR(20) NOT NULL COMMENT 'Estado: received, interpreted, validated, effected ou error'");
    }
};
